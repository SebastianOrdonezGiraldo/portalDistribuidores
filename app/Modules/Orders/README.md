# Orders Module

## Proposito

Gestiona el flujo comercial de carrito, checkout, creacion y edicion de pedidos,
estados, inventario asociado, PDF de cotizacion y notificaciones por correo.

## Responsabilidades

- Mantener el carrito en sesion.
- Crear pedidos desde checkout con snapshots de producto/variante.
- Un carrito = un pedido: `CartService::checkoutKey()` (`cart-{id}` del carrito en BD o `guest-{token}` de sesion; el token lo crea `add()`, nunca un GET) y `cart_fingerprint` viajan ocultos en el checkout y ambos son obligatorios en `POST /orders` (sin ellos se vuelve al checkout). La clave se guarda en `orders.idempotency_key` (UNIQUE) y en `order_checkout_keys`, que sobrevive al borrado del pedido (un carrito nunca se convierte dos veces). Carritos de invitado sin token (anteriores) se descartan con aviso, tambien antes del login. `POST /orders`, `POST /login` y las mutaciones del carrito se serializan por sesion (`Route::block`), y la revocacion de vinculos de invitado se registra en `revoked_guest_sessions` y se consulta al usar el vinculo, asi cubre tambien un pedido que confirme despues de vencer el lock. Un id de sesion revocado tampoco puede usar su lista `orders.guest_access` (`GuestOrderAccess::sessionGrants`, usado por pedidos y comprobantes). Fuera de alcance por diseno: los enlaces de comprobante (`PaymentUploadToken`) son credenciales propias del pedido, con su TTL, pensadas para abrirse en otro dispositivo; la revocacion del login no los invalida, ni los emitidos antes ni una regeneracion en curso. `orders:assert-checkout-infrastructure` valida en el deploy la cola/cache cargadas.
- Orden de bloqueos al crear un pedido: fila `carts` (FOR UPDATE + verificacion de lineas) -> `products`/`product_variants` FOR UPDATE en orden de id, antes de insertar `order_items` (sus FKs toman FOR KEY SHARE) -> pedido, items y HOLDs -> borrado de esa fila `carts` exacta (cascada a `cart_items`) al final de la transaccion. La edicion de pedidos (`UpdateOrderAction`) bloquea el pedido y luego productos/variantes (lineas nuevas y HOLDs existentes) en orden de id antes de reescribir items, via `OrderInventoryService::lockInventoryRows`. Las mutaciones del carrito toman `carts` -> `cart_items`; los borrados de catalogo `products` -> `cart_items`. No mover el borrado del carrito antes de las reservas.
- Validar y aplicar transiciones de estado.
- Crear, ajustar y liberar HOLDs locales sin mutar el stock base sincronizado.
- Generar PDFs privados de cotizacion.
- Enviar correos mediante jobs en cola.
- Exponer detalle, confirmacion y descarga de PDF de pedido.

## No debe contener

- Reglas de administracion de producto.
- Definicion de categorias o busqueda de catalogo.
- Reglas de documentos protegidos de producto.
- Permisos globales fuera de policies/capacidades existentes.

## Puntos de entrada

- `routes/web.php` para carrito, checkout y pedidos publicos.
- `Actions/CreateOrderAction.php`
- `Actions/UpdateOrderAction.php`
- `Services/Cart/CartService.php`
- `Services/OrderStatusTransitionService.php`
- `Listeners/GenerateOrderPdfListener.php`

## Colabora con

- `Catalog`: productos, variantes, precios y stock.
- `Inventory`: auditoria de movimientos de stock.
- `Company`: historial, edicion y reorden de distribuidor.
- `Admin`: operaciones internas sobre pedidos.
- `Shared`: `OrderStatus`, excepciones y value objects.

## Archivos clave para empezar

- `Http/Controllers/CartController.php`
- `Http/Controllers/CheckoutController.php`
- `Http/Controllers/OrderController.php`
- `Actions/CreateOrderAction.php`
- `Services/OrderInventoryService.php`
- `Services/OrderPdfGenerator.php`
- `Jobs/GenerateOrderPdfJob.php`
- `Jobs/SendOrderNotificationEmailJob.php`

## Notas actuales

- El evento principal es `OrderPlaced -> GenerateOrderPdfListener`.
- El listener encadena `GenerateOrderPdfJob` y luego
  `SendOrderNotificationEmailJob`; no hay listener separado de email.
- El flujo normal no requiere aprobacion interna de empresa.

## Pago manual e inventario

- `order_status` y `payment_status` son ortogonales. Validar pago pone
  `payment_status=validated` y mantiene el pedido en `submitted`.
  No se puede despachar si el pago no es `validated` o `not_applicable`.
- `products.stock` y `product_variants.stock` son el stock base. La disponibilidad
  es `stock - reserved_stock`, donde `reserved_stock` es una proyeccion atomica
  y auditable de `inventory_holds` activos.
- Solo `submitted` mantiene HOLD. Cancelar o expirar el pago libera el HOLD sin
  aumentar el stock base.
- Las cotizaciones (`not_applicable`) apartan unidades por 1 dia (`quote_expires_at`).
  `quotes:expire` corre cada 5 minutos, libera el HOLD y marca `quote_expired_at`;
  el pedido sigue en `submitted`. El asesor puede reactivarla (aparta de nuevo por
  1 dia si hay stock), venderla o cancelarla.
- Las cotizaciones anteriores a esa regla tienen `quote_expires_at` nulo y no vencen
  solas. `php artisan quotes:old` las lista; `--release=CTC-000123` libera una.
- `submitted -> sold` confirma que la FVE ya fue registrada, libera el HOLD local
  y no consulta ContaPyme. La sincronización de stock es independiente.

## Edicion, despacho y avisos

- Al editar, lo cotizado conserva su precio (`OrderItem::quotedPrices()`) y lo nuevo
  entra al precio de hoy. La nota del historial dice si el total cambio.
- Con comprobante enviado o validado (`Order::paymentLocksItems()`) solo se corrigen
  contacto y entrega. `UpdateOrderAction` lo verifica con el pedido bloqueado.
- Despachar exige numero de guia o una nota. La guia se corrige despues con
  `OrderStatusTransitionService::updateShipping()`. El cliente la ve cuando
  `OrderStatus::hasLeftWarehouse()`.
- `SendOrderStatusNoticeJob` le escribe al cliente cuando el admin despacha, cancela o
  corrige la guia. El contacto es el asesor asignado hoy, no el del dia del pedido.
- Detalle de pedido sin login: solo sesion `orders.guest_access`. El magic
  link de comprobante es la puerta publica cross-device (token hasheado).
- `Support/OrderAccess` decide quien abre un pedido o genera su enlace de comprobante.
- `cart_fingerprint` incluye los precios: si cambian con el checkout abierto, el cliente
  vuelve a el con lo que escribio y confirma el total nuevo.
- `php artisan payments:prune-upload-links` corre a diario y borra los enlaces de
  comprobante 30 dias despues de vencer. `--dry-run` solo cuenta.
