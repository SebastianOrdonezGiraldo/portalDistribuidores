# Catalog Module

## Proposito

Gestiona el catalogo comercial: productos, variantes, atributos, fotos,
documentos, videos, busqueda, importacion, carga segura y stock manual visible
para compra.

## Responsabilidades

- Exponer catalogo publico y detalle de producto.
- Crear, actualizar, duplicar e importar productos desde Admin.
- Gestionar variantes, atributos, fotos, documentos y videos.
- Implementar busqueda con SQL y ranking local.
- Validar cargas de archivos y limites de upload.
- Actualizar stock manual de productos y variantes.
- Calcular y presentar la etiqueta comercial `NUEVO` de los productos.

## No debe contener

- Creacion de pedidos o reglas de checkout.
- Historial/auditoria de movimientos de stock; eso vive en Inventory.
- Descarga protegida final de documentos; eso vive en Documents.
- Reglas administrativas de alto nivel propias de Admin.

## Puntos de entrada

- `routes/web.php` para catalogo publico y detalle.
- `routes/admin.php` para CRUD, media, importacion y stock.
- `Http/Controllers/CatalogController.php`
- `Http/Controllers/ProductController.php`
- Admin usa `Actions`, `Services` y `Http/Requests` de este modulo.

## Colabora con

- `Categories`: filtros, arbol, descendientes y breadcrumbs.
- `Documents`: descarga protegida y tracking de documentos.
- `Orders`: lineas de carrito y snapshots de pedido.
- `Inventory`: movimientos de stock.
- `Shared`: contratos, enums, normalizadores y value objects.

## Archivos clave para empezar

- `Models/Product.php`
- `Queries/PostgresSearchEngine.php`
- `Services/ProductStockService.php`
- `Services/ProductVariantSyncService.php`
- `Services/ProductBulkImportService.php`
- `Services/ProductPriceHistory.php`
- `Services/ProductRemover.php`
- `Actions/DuplicateProductAction.php`
- `Security/SafeUploadValidator.php`

## Notas actuales

- El stock operativo es manual/portal-owned en productos y variantes.
- Un precio en $0 significa "sin publicar", nunca gratis. `Orders\Pricing\SalePrice`
  decide si se puede pedir; `Support/PriceReview` arma la lista "Precios por revisar".
- Cada cambio de precio queda en `product_price_changes` desde los eventos del modelo.
  Un `update()` directo por query builder no deja historial: usa el modelo.
- `ProductRemover` solo elimina productos que nunca se pidieron; los demas se desactivan.
  Lo mismo hace `ProductVariantSyncService` con las variantes.
- La importacion CSV cambia solo las columnas que trae el archivo, muestra los cambios
  antes de aplicarlos y no toca el stock que administra ContaPyme.
- Los montos se escriben como "45.000": `Shared\Support\NumberInput` en el servidor y
  `resources/js/lib/amount.js` en el navegador siguen las mismas reglas.
- La primera foto (`sort_order`) es la principal. El orden llega en `photo_order[]`.
- La etiqueta `NUEVO` se controla con `products.is_new` y la fecha opcional
  `products.new_until`. `Product::isCurrentlyNew()` es la unica fuente de
  verdad: una fecha igual al dia actual sigue vigente usando
  `config('app.timezone')`; no se persiste un tercer campo de estado.
- La configuracion de la etiqueta vive solo en el formulario administrativo de
  creacion/edicion. El listado `/admin/products` no muestra columnas, filtros ni
  acciones relacionadas.
- `PostgresSearchEngine` prefiltra candidatos en SQL y rankea en PHP.
- Los documentos protegidos se adjuntan aqui, pero se descargan por Documents.
- Si agregas un tipo de documento protegido, revisa `Shared\Enums\DocumentType`.
