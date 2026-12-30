# AuthAccess Module

## Proposito

Agrupa el acceso de distribuidores, roles de usuario, middleware de rol y correos
relacionados con activacion o verificacion de cuentas.

## Responsabilidades

- Representar distribuidores con `Models/Distributor.php`.
- Restringir rutas por rol con `Middleware/RoleMiddleware.php`.
- Enviar correos de registro, activacion y verificacion.
- Mantener relaciones de distribuidor con usuarios, pedidos y datos de empresa.

## No debe contener

- Formularios de login/registro genericos de Breeze.
- Reglas de pedido, catalogo o inventario.
- Pantallas administrativas completas; eso vive en Admin.

## Puntos de entrada

- Middleware `role:*` usado por `routes/admin.php` y `routes/company.php`.
- Relaciones desde `App\Models\User`.
- Correos disparados desde controladores o servicios de acceso/admin.

## Colabora con

- `Company`: datos empresariales ligados al distribuidor.
- `Orders`: historial y relacion de pedidos por distribuidor.
- `Shared`: `UserRole` y `DistributorStatus`.

## Archivos clave para empezar

- `Models/Distributor.php`
- `Middleware/RoleMiddleware.php`
- `Mail/DistributorRegistrationNotificationMail.php`
- `Mail/DistributorAccountActivatedMail.php`
- `Mail/EmailVerificationCodeMail.php`

## Notas actuales

- `Services/DistributorStatusService` es la unica via para cambiar el estado de una
  empresa: valida el paso, exige asesor al activar y envia el correo que corresponde.
- `Services/AccountInvitationService` crea la cuenta de un cliente sin contrasena y le
  envia un enlace de un solo uso (broker `invitations`, 7 dias). El correo no va a la
  cola para que el token no quede guardado en `jobs`.
- `Rules/CurrentPassword` valida la contrasena de quien tiene la sesion abierta y frena
  los intentos por cuenta. Usala en lugar de la regla `current_password` de Laravel.
- Cambiar o recuperar la contrasena cierra la cuenta en los demas equipos
  (`App\Http\Middleware\EndSessionsAfterPasswordChange`) y `Services/AccountChangeNotifier`
  avisa por correo. Un cambio de correo se avisa al correo anterior.
- `Services/DistributorHistory` guarda en `distributor_changes` quien cambio estado,
  nivel, asesor, Razon Social o NIT. Se dispara desde el modelo: un `update()` masivo
  por consulta no queda registrado.
- `Queries/DistributorSearch` busca por nombre, NIT, contacto, correo, telefono o ciudad.
- Los permisos finos no deben vivir en el middleware; usa helpers de `User`,
  policies o gates segun corresponda.
- `Distributor` es la entidad puente entre usuarios tipo distribuidor, empresa y
  pedidos.
