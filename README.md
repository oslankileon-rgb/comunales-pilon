# Servicios Comunales de Pilón

Plataforma web **mobile-first / PWA** para la Empresa Municipal de Servicios Comunales de Pilón, Granma. Permite gestionar contratos de recogida de desechos, la hoja de ruta diaria del cochero, solicitudes funerarias y de mantenimiento de bóvedas, y la conciliación de pagos por Transfermóvil, EnZona y efectivo.

Construida con **PHP nativo (7.0 / 8.x)**, **MySQL / MariaDB**, **PDO**, **HTML5, CSS y JavaScript vanilla**, y **Leaflet 1.9.4 servido localmente**.

---

## 1. Módulos y roles

| Rol | Acceso principal | Funciones |
| --- | --- | --- |
| `ADMIN` | `/admin/dashboard.php` | Panel, usuarios y roles, contratos, rutas, zonas y calles, catálogo de servicios, solicitudes funerarias, conciliación de pagos y cierre de caja |
| `CAJERO_COMUNALES` | `/pagos/admin_confirmaciones.php` | Validación de transferencias, aprobación/rechazo de confirmaciones y cierre diario |
| `CLIENTE` | `/cliente/dashboard.php` | Registro, contratos de desechos, solicitudes funerarias, confirmación de pagos y comprobantes |
| `COCHERO` | `/cochero/hoja_ruta.php` | Ruta del día, llamadas, marcación `Recogido` / `Sin basura` / `Incidencia`, mapa y cola offline |
| `OPERARIO_FUNERARIO` | `/operario/servicios.php` | Toma de órdenes, cambio a `PAGADO`, `EN_PROCESO` y `FINALIZADO` |

El control de acceso se valida en **cada endpoint** con `require_roles()`. Las consultas usan PDO con sentencias preparadas y todos los formularios incluyen token CSRF.

> **Cuentas de trabajadores:** solo un usuario `ADMIN` puede crear cocheros, cajeros, operarios funerarios y otros administradores desde `/admin/usuarios.php`. El registro público (`/auth/registro.php`) siempre crea cuentas `CLIENTE`; no acepta ni procesa un rol enviado por el navegador.

> **Mi perfil:** los cinco roles disponen de `/perfil.php`, enlazado desde el botón **Mi perfil** de la cabecera y desde el pie de página. Cada persona puede cambiar su propia contraseña y actualizar su teléfono de contacto.

### 1.1 Mi perfil (autoservicio)

`/perfil.php` es la página de cuenta para todos los usuarios autenticados. No requiere cambios en la base de datos y funciona sobre instalaciones ya desplegadas.

| Sección | Qué puede hacer el usuario |
| --- | --- |
| Datos de la cuenta | Consultar nombre, carnet, rol, alta y último acceso. Nombre y carnet son de solo lectura: la administración es la única que los corrige. |
| Teléfono móvil | Actualizar el número que la caja compara con el SMS real de Transfermóvil o EnZona. Se valida y se guarda en formato de 8 dígitos. |
| Dirección y ubicación | Corregir calle, número, entrecalles y el pin del mapa. Se bloquea si el cliente tiene un contrato de desechos `ACTIVO`, para no desviar la hoja de ruta del cochero. |
| Cambiar contraseña | Exige la contraseña actual, mínimo 8 caracteres con letras y números, confirmación y que sea distinta de la anterior. El cambio rota el token CSRF y regenera el ID de sesión. |
| Accesos rápidos | Atajos a las páginas principales del rol y un botón para cerrar la sesión en el dispositivo. |

La contraseña se limita a **5 intentos fallidos por sesión cada 15 minutos**. Si alguien la olvidó, la administración puede generar una clave temporal en **Usuarios → Contraseña** (`/admin/usuarios.php?clave=ID`); el cambio de la propia clave nunca se hace desde ese panel.

---

## 2. Requisitos

- PHP 7.0 o superior con extensiones `pdo_mysql`, `fileinfo`, `mbstring` (recomendada) y `openssl`.
- MySQL 5.7+ o MariaDB 10.3+ con InnoDB y `utf8mb4`.
- Apache con `mod_headers` (recomendado) o Nginx equivalente.
- Escritura para el usuario del servidor web en `storage/comprobantes/` y `storage/pagos/`.

No se requiere Composer, Node ni frameworks de frontend.

---

## 3. Instalación local

1. Copie el proyecto en el directorio público del servidor, por ejemplo:
   - `C:\xampp\htdocs\comunales-pilon`
   - `/var/www/html/comunales-pilon`
2. Cree la base de datos:

```sql
CREATE DATABASE comunales_pilon
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

3. Importe el esquema completo (13 tablas) y la cuenta administradora inicial:

```bash
mysql -u root -p comunales_pilon < sql-instalacion-completa.sql
```

   Desde phpMyAdmin: seleccione la base y use **Importar → sql-instalacion-completa.sql**.

   Ese script crea las **13 tablas** de la versión actual y deja la plataforma en blanco: sin zonas, sin catálogo, sin contratos y con una sola cuenta `ADMIN`. Es el mismo script que se usa en el hosting definitivo.

   Si ya tiene una instalación anterior con datos reales, **no** importe `sql-instalacion-completa.sql` (borra las tablas). Haga una copia de seguridad y ejecute en phpMyAdmin `sql/actualizar_plataforma.sql`; agrega los campos y tablas que necesita la versión actual sin eliminar los datos existentes.

4. Configure las credenciales desde las variables de entorno del hosting o la nube. Se admite `DATABASE_URL` (por ejemplo, `mysql://usuario:contraseña@host:3306/nombre_base`) o variables separadas:

   - `DB_HOST`, `DB_PORT`
   - `DB_NAME` o `DB_DATABASE`
   - `DB_USER` o `DB_USERNAME`
   - `DB_PASS` o `DB_PASSWORD`
   - `DB_CONNECTION` (`mysql` o `mariadb`, opcional)

   Si se configuran a la vez, las variables separadas tienen prioridad sobre `DATABASE_URL`. Para MariaDB, `DATABASE_URL` también puede usar el esquema `mariadb://`. No escriba contraseñas en el repositorio. Si el hosting no permite variables de entorno, cree `config/db.local.php` a partir del ejemplo:

```bash
cp config/db.local.example.php config/db.local.php
```

5. Ajuste la zona horaria y el entorno si es necesario:

```apache
SetEnv APP_ENV development
SetEnv APP_TIMEZONE America/Havana
```

   En producción deje `APP_ENV` en `production` (valor por defecto).

6. Abra `http://localhost/comunales-pilon/`. La constante `BASE_URL` se calcula automáticamente para raíz de dominio o subcarpeta. Si usa un dominio con proxy inverso, defina `APP_BASE_URL`.

7. Verifique permisos de escritura:

```bash
chmod -R 775 storage
```

   El servidor web debe poder crear subcarpetas dentro de `storage/comprobantes/` y `storage/pagos/`.

### 3.1 Instalación en hosting ETECSA con base vacía

La instalación se hace **desde un script SQL**, no desde un instalador PHP. El archivo `sql-instalacion-completa.sql` crea las 13 tablas y deja únicamente una cuenta `ADMIN`.

1. Cree la base de datos desde el panel del hosting (por ejemplo `comunales`).
2. Abra **phpMyAdmin**, seleccione esa base y entre en **Importar**.
3. Seleccione `sql-instalacion-completa.sql` y confirme la importación. El script elimina las tablas que existan con esos nombres y las vuelve a crear.
4. Cree `config/db.local.php` a partir de `config/db.local.example.php` con el host, puerto, nombre de la base, usuario y contraseña que dio el hosting:

```php
<?php
return [
    'host' => 'sqlXXX.infinityfree.com',
    'port' => '3306',
    'name' => 'if0_XXXXXXXX_comunales',
    'user' => 'if0_XXXXXXXX',
    'pass' => 'SuContraseñaReal',
];
```

   Ese archivo es privado: no lo suba al repositorio ni lo comparta.
5. Abra el sitio y entre con la cuenta inicial **carnet `75010112345`, contraseña `Comunales2026!`**. Cámbiela de inmediato desde **Mi perfil**.

Después de la instalación la plataforma queda en blanco: sin zonas, sin catálogo, sin contratos y con un solo usuario administrador. Entre con esa cuenta y cree primero las zonas y calles, después el catálogo de servicios y por último las cuentas de cocheros, cajeros y operarios.

> El script es destructivo con las tablas que crea: no lo importe sobre una base con información que deba conservar. Para bases existentes use `sql/actualizar_plataforma.sql`.

### 3.2 Si el hosting devuelve error 500

Suba y abra, en este orden, estos archivos de diagnóstico. Elimínelos al terminar.

1. `probar.html` → confirma que la carpeta del sitio es la correcta y que Apache sirve archivos.
2. `probar.php` → confirma que PHP se ejecuta. Muestra versión, extensiones, permisos de `storage/` y los últimos errores.
3. `diagnostico.php?clave=PilonDiagnostico2026` → comprueba versión de PHP, extensiones, escritura y conexión a la base.

Los errores de la aplicación se guardan en `storage/php-error.log` (visible también al final de `probar.php` y de `diagnostico.php`). Si ese archivo no aparece, el servidor no permite escribir en `storage/`; asígnele permisos 775.

---

## 4. Cuenta inicial

`sql-instalacion-completa.sql` crea **una sola cuenta**:

| Rol | Carnet | Contraseña |
| --- | --- | --- |
| `ADMIN` | `75010112345` | `Comunales2026!` |

> Cambie esa contraseña en el primer acceso desde **Mi perfil**. El hash bcrypt del seed es compatible con `password_verify()`.

El resto de las cuentas se crean después:

- **Personal** (`COCHERO`, `CAJERO_COMUNALES`, `OPERARIO_FUNERARIO`, otros `ADMIN` o `CLIENTE`): entre como administración y use **Usuarios → Crear usuario**. Puede asignar el rol, cambiarlo después y activar o desactivar la cuenta.
- **Clientes**: pueden registrarse solos desde `/auth/registro.php`; ese formulario siempre crea `CLIENTE`.

Cada persona cambia su propia clave y su teléfono en `/perfil.php`. Si olvidó la contraseña, la administración genera una temporal en **Usuarios → Contraseña** y la entrega en persona.

---

## 5. Estructura del proyecto

```text
comunales-pilon/
├── admin/                  Panel, usuarios, contratos, rutas, zonas y catálogo
│   ├── zonas.php           CRUD de calles, repartos y sectores
│   ├── servicios.php       CRUD del catálogo funerario y de bóvedas
│   └── usuarios.php        Alta de personal, roles, filtros y estado de cuentas
├── assets/
│   ├── css/app.css         Sistema de diseño responsive
│   ├── js/app.js           Navegación, formularios, tarifas y PWA
│   ├── js/hoja-ruta.js     Mapa del cochero y cola offline
│   ├── js/map-picker.js    Selección de ubicación en Leaflet
│   ├── icons/              Iconos PWA y favicon
│   └── vendor/leaflet/     Leaflet 1.9.4 local
├── auth/                   Login, registro y logout
├── cliente/                Panel y contratos del cliente
├── cochero/                Hoja de ruta y endpoint de marcación
├── config/                 Configuración y conexión PDO
├── includes/               Bootstrap, sesión, RBAC, helpers y layout
├── operario/               Órdenes funerarias
├── perfil.php              Mi perfil: contraseña, teléfono y dirección (todos los roles)
├── pagos/                  Confirmaciones, conciliación y comprobantes
│   ├── reportar_transferencia.php   Formulario del cliente
│   ├── procesar_reporte_pago.php    Endpoint de registro
│   ├── admin_confirmaciones.php     Bandeja de caja/administración
│   ├── admin_procesar_pago.php      Endpoint de aprobación/rechazo
│   ├── reporte_diario.php           Cierre de caja imprimible
│   ├── exportar_reporte_diario.php  Descarga CSV del cierre
│   └── obtener_historial_pagos.php  Historial JSON
├── servicios/              Catálogo y solicitud funeraria
├── sql/                    Migración para instalaciones existentes
├── storage/comprobantes/   Capturas privadas (no accesibles por URL directa)
├── storage/pagos/          Imágenes QR y comprobantes privados
├── sql-instalacion-completa.sql   Esquema completo (13 tablas) + cuenta ADMIN inicial
├── manifest.webmanifest    Manifiesto PWA
├── sw.js                   Service worker
└── offline.html            Página de respaldo sin conexión
```

---

## 6. Flujos de prueba recomendados

### Cliente

1. Entre con el carnet de un cliente registrado.
2. Cree una solicitud de contrato de desechos y verifique que queda `PENDIENTE`.
3. Registre una solicitud funeraria seleccionando servicios del catálogo; compruebe el presupuesto calculado.
4. Abra **Confirmar pago**, seleccione el contrato o servicio, el mes y escriba el **número de transacción** que aparece en el mensaje SMS de Transfermóvil o EnZona. El pago queda `PENDIENTE`.
5. Intente reportar el mismo número otra vez: debe responder “ya ha sido registrado o está pendiente de revisión”.
6. Consulte el historial; si fue rechazado verá el motivo. También puede usar el flujo legado de efectivo/comprobante.

### Administración y caja

1. Apruebe el contrato pendiente y asígnelo a una zona desde **Rutas** (solo administración).
2. Abra **Funerarios** y **Órdenes** para revisar las solicitudes.
3. Abra **Confirmaciones** y compare el número de transacción, el monto y el teléfono registrado con el **mensaje SMS real** recibido en el teléfono de la caja. No hay API de Transfermóvil: esa comparación manual es la única validación.
4. Marque la casilla de verificación del mensaje y apruebe; el sistema no permite aprobar sin esa confirmación. Para rechazar debe escribir el motivo.
5. Compruebe que al aprobar un pago de desechos el contrato pasa a `ACTIVO` y guarda periodo/mes; al aprobar un servicio funerario la orden pasa a `PAGADO` (o conserva `EN_PROCESO` si ya había comenzado).

### Administración de usuarios, zonas y catálogo

1. En **Usuarios**, cree cuentas para cocheros, cajeros, operarios funerarios y otros administradores. Ese formulario es el único que permite asignar roles de trabajador; el registro público siempre crea clientes.
2. Use los filtros por nombre, carnet, teléfono o rol para localizar una cuenta. Puede cambiar su rol o activarla/desactivarla; el sistema impide que el último administrador activo se desactive o pierda el rol.
3. En **Zonas**, agregue, edite, ordene o desactive las calles, repartos y sectores reales de Pilón. Una zona con contratos o rutas asignadas no se puede eliminar: desactívela para conservar el historial.
4. En **Catálogo**, cree categorías funerarias o de bóveda y agregue o actualice servicios y precios. En **Contratos**, ajuste las tarifas predeterminadas de desechos y, si hace falta, el precio mensual de cada contrato.
5. En **Catálogo → Transfermóvil y código QR**, escriba el titular y la cuenta receptora y cargue la imagen QR oficial emitida para esa cuenta. El archivo QR no se genera automáticamente: debe corresponder a la cuenta que recibirá los pagos.

### Caja

1. Entre con una cuenta `CAJERO_COMUNALES`; el sistema abre directamente la bandeja de confirmaciones.
2. Verifique que solo puede aprobar/rechazar pagos y no accede al panel de administración.
3. Confirme que no puede aprobar sin marcar la casilla de verificación del mensaje de Transfermóvil.
4. Confirme que un pago ya procesado no puede volver a aprobarse o rechazarse.
5. Abra **Cierre del día**, seleccione la fecha y compruebe el total y el desglose por servicio.
6. Pulse **Descargar CSV** y abra el archivo en Excel: debe incluir número de confirmación, número de transacción, cliente, CI, teléfono, servicio, periodo/mes y monto de cada pago aprobado.
7. Pulse **Imprimir / PDF** y verifique que el documento incluye el total y los espacios de firma para caja y Economía.

### Cochero

1. Inicie sesión con una cuenta `COCHERO` que tenga ruta programada para hoy.
2. revise las zonas y paradas ordenadas por calle.
3. use **Llamar** para abrir el marcador telefónico.
4. Marque una parada como `Recogido`, `Sin basura` o `Incidencia`; el mapa y el resumen se actualizan.
5. Active el modo avión, marque otra parada y compruebe el aviso de cola local; al recuperar la conexión la marca se sincroniza.

### Operario

1. Abra una orden `SOLICITADO` y use **Tomar e iniciar**.
2. Finalice la orden y verifique el historial.

### Mi perfil (todos los roles)

1. Entre con cualquier cuenta y pulse **Mi perfil** en la cabecera.
2. Cambie el teléfono y el perfil debe confirmar que la caja usará ese número al validar pagos.
3. Intente cambiar la contraseña con una actual incorrecta y con una débil: ambas deben rechazarse.
4. Cambie la contraseña correctamente y compruebe que la anterior ya no entra y la nueva sí.
5. Como cliente con contrato `ACTIVO`, verifique que la dirección solo se muestra y que el mapa no aparece.
6. Como cliente sin contrato, mueva el pin del mapa y guarde la dirección.
7. Como administración, abra **Usuarios → Contraseña** en otra cuenta y confirme que la clave temporal funciona; en su propia fila el sistema lo envía a **Mi perfil**.

---

## 7. Decisiones funcionales

- **Desechos:** contratos `RESIDENCIAL`, `COMERCIAL` y `ESTATAL` con tarifa mensual, frecuencia semanal y dirección estructurada.
- **Ruta:** las paradas se agrupan por zona y calle, ordenadas por `orden_ruta` y número de vivienda. La ausencia de fila en `recogidas_diarias` significa `PENDIENTE`.
- **Funerarios:** el catálogo incluye capilla, ataúd, carroza, traslado, inhumación, preparación y servicios de bóveda (limpieza, montaje, tapa, reparación, sellado, pintura y rotulación).
- **Pagos:** no existe API de Transfermóvil/EnZona. El cliente reporta el número de transacción del mensaje SMS y la caja aprueba comparando manualmente número, monto y teléfono con el mensaje recibido. No se integra pasarela bancaria real.
- **Confirmaciones de transferencia:** se guardan en `pagos_confirmaciones` con tipo (`DESECHOS_SOLIDOS`, `MANTENIMIENTO_BOVEDA`, `SERVICIO_FUNERARIO`), referencia, monto, código, periodo y mes. Un código solo puede existir una vez en estado `PENDIENTE` o `APROBADO`; al rechazarse puede reutilizarse.
- **Aprobación transaccional:** el pago de desechos activa el contrato y registra `ultimo_periodo_pagado`, `ultimo_mes_pagado` y `fecha_ultimo_pago`. Los servicios funerarios pasan de `SOLICITADO` a `PAGADO` y conservan `EN_PROCESO`/`FINALIZADO` si ya estaban en ejecución. `EN_EJECUCION` se representa con el estado existente `EN_PROCESO`.
- **Rechazo:** exige `motivo_rechazo`; el cliente lo ve en su historial.
- **Cierre de caja:** solo `ADMIN` y `CAJERO_COMUNALES` acceden a `/pagos/reporte_diario.php`. El cierre lista los pagos `APROBADO` validados en la fecha (por `fecha_validacion`), con total y desglose por servicio. Se puede descargar en CSV para Excel o imprimir/guardar como PDF con espacios de firma para caja y Economía.
- **Usuarios y roles:** solo `ADMIN` crea cuentas de trabajadores desde `/admin/usuarios.php`. El registro público inserta siempre `rol = CLIENTE` e ignora cualquier rol enviado en el POST.
- **Mi perfil:** cada usuario autenticado cambia su propia contraseña, su teléfono y —si no tiene contrato activo— su dirección desde `/perfil.php`. Nombre y carnet quedan de solo lectura. La administración solo genera claves temporales para terceros.
- **Zonas:** las calles y repartos se administran en `/admin/zonas.php`. Las zonas desactivadas desaparecen de nuevas solicitudes y de la programación de rutas, pero no borran contratos ni marcas históricas.
- **Catálogo:** las categorías y los servicios se administran en `/admin/servicios.php`. La desactivación oculta el ítem a los clientes; la eliminación solo se permite si nunca se usó. Las solicitudes guardan `nombre_snapshot` y `precio_snapshot`.
- **Tarifas:** los importes iniciales son un **punto de partida** (25, 120 y 250 CUP). Administración puede cambiar las tarifas base para nuevas solicitudes y editar el precio de cada contrato; los presupuestos funerarios ya solicitados conservan su importe.
- **QR de Transfermóvil:** administración configura titular, cuenta/teléfono e imagen QR oficial. El QR se presenta junto al monto en los formularios de transferencia; no existe integración directa con la pasarela bancaria.

---

## 8. Seguridad implementada

- Contraseñas con `password_hash()` / `password_verify()` y rehash automático. El cambio de clave en **Mi perfil** exige la contraseña actual, rota el token CSRF y regenera el ID de sesión; se limitan los intentos fallidos a 5 por sesión cada 15 minutos.
- PDO con `ATTR_EMULATE_PREPARES => false` y parámetros vinculados.
- Tokens CSRF por sesión en todos los POST.
- Cookies `HttpOnly`, `SameSite=Lax`, `Secure` bajo HTTPS y `session.use_strict_mode`.
- Regeneración de ID de sesión al iniciar sesión y al cerrar sesión.
- Límite de intentos de login por sesión (5 intentos / 15 minutos).
- RBAC en cada endpoint, incluidos los endpoints JSON (`ADMIN` y `CAJERO_COMUNALES` para conciliar).
- Alta de trabajadores restringida a `ADMIN`; el registro público fija `rol = CLIENTE` en el servidor e ignora roles inyectados. El último administrador activo está protegido contra desactivación o cambio de rol.
- Escape HTML con `htmlspecialchars()` en todas las salidas dinámicas.
- Códigos de transferencia normalizados y protegidos por un índice único sobre columna generada; no se aceptan duplicados activos.
- Aprobación/rechazo dentro de `beginTransaction()` / `commit()` / `rollBack()` para no dejar contratos u órdenes inconsistentes.
- Cabeceras `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y `Permissions-Policy`.
- Comprobantes almacenados fuera del árbol público lógico y servidos solo por `pagos/comprobante.php` tras validar propietario o administrador.
- Los directorios `config/`, `includes/` y `storage/` incluyen su propio `.htaccess` que bloquea el acceso directo. El `.htaccess` raíz es mínimo para máxima compatibilidad con hostings compartidos; no suba archivos `.sql`, respaldos ni documentación al servidor.
- Validación de MIME real con `finfo`, tamaño máximo de 4 MB y nombres aleatorios para capturas.
- Service worker **no cachea** páginas autenticadas ni datos personales; solo assets estáticos, `offline.html` y un número limitado de tiles OSM.

### Lista de verificación antes de publicar

- [ ] Eliminar del servidor los archivos de diagnóstico (`probar.php`, `probar.html`, `diagnostico.php`, `info.php`) y las guías (`README.md`, `LEEME-INFINITYFREE.txt`).
- [ ] Cambiar la contraseña de la cuenta administradora inicial (desde **Mi perfil**) y crear solo las cuentas necesarias.
- [ ] Sustituir tarifas, catálogo y datos de ejemplo por los oficiales.
- [ ] Configurar HTTPS y `APP_ENV=production`.
- [ ] Revisar permisos de `storage/comprobantes/`.
- [ ] Verificar copias de seguridad de la base de datos y de los comprobantes.
- [ ] Ajustar `upload_max_filesize` y `post_max_size` si se requiere más de 4 MB.
- [ ] Revisar la política de privacidad y el tratamiento de datos personales.

---

## 9. PWA y uso con conexión lenta

- `manifest.webmanifest` define instalación, iconos, colores y atajos.
- `sw.js` precarga CSS, JS, Leaflet, iconos y `offline.html`.
- Las navegaciones usan **network-first**; si no hay red se muestra `offline.html` (las páginas privadas no se guardan).
- Los tiles de OpenStreetMap usan **stale-while-revalidate** con un máximo de 120 teselas.
- En la hoja de ruta, las marcas sin conexión se guardan en `localStorage` y se sincronizan al recuperar la señal mediante un endpoint idempotente (`ON DUPLICATE KEY UPDATE`).

---

## 10. Despliegue en hosting compartido

1. Suba los archivos fuera de directorios con listado público; mantenga `storage/` protegido por `.htaccess` o reglas del servidor.
2. Cree la base desde el panel del hosting e importe `sql-instalacion-completa.sql` con phpMyAdmin (vea la sección 3.1). Para una base existente use `sql/actualizar_plataforma.sql`.
3. Configure `config/db.local.php` con las credenciales del hosting.
4. Si la aplicación vive en una subcarpeta, `BASE_URL` se detecta automáticamente; si el proxy no lo permite, defina `APP_BASE_URL` (por ejemplo `/comunales`).
5. Compruebe que las rutas `assets/vendor/leaflet/*` responden correctamente y que el certificado HTTPS está activo.
6. Realice una prueba de extremo a extremo con cada rol.

### Nginx (equivalente mínimo)

```nginx
location ~ /(config|includes|storage)/ {
    deny all;
    return 403;
}

location ~* \.(sql|log|md|ini|env|bak|old)$ {
    deny all;
    return 403;
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

---

## 11. Limitaciones conocidas de esta entrega

- No se incluye pasarela de pago automática: la conciliación es manual, como exige el flujo municipal.
- El envío de notificaciones por SMS/correo no está implementado.
- La validación del lado del servidor se probó con `php -l` (PHP 8.3) y con pruebas de extremo a extremo contra MariaDB 10.11: reporte del cliente, bloqueo de códigos duplicados, reutilización tras rechazo, aprobación transaccional, rechazo con motivo obligatorio, historial JSON, cierre diario, CRUD de zonas y catálogo, alta de roles, control de acceso por rol y el autoservicio de **Mi perfil** (teléfono, dirección y cambio de contraseña). Aun así, repita la importación y las pruebas en la instancia definitiva del hosting.
- Los mapas dependen de OpenStreetMap; en redes restringidas pueden requerir un proxy de teselas o un servidor local de mapas.
- El script de instalación deja dos categorías y tres tarifas de desechos como punto de partida; sustitúyalas por los datos oficiales desde **Contratos**, **Zonas** y **Catálogo**.

---

## 12. Licencia y uso

Proyecto desarrollado para la Empresa Municipal de Servicios Comunales de Pilón. Ajuste textos, tarifas y datos institucionales antes de su puesta en producción.
