# Publicar el Kiosko RH en IIS (Windows)

Esta guía deja el sistema en una PC o servidor Windows de la intranet:

- **Kiosco:** `http://IP-DEL-SERVIDOR/`
- **Panel de administración:** `http://IP-DEL-SERVIDOR/admin`

Es para un servidor **con internet**: baja el código directo del repositorio con Git y cada versión nueva llega con `git pull`. El sistema en sí funciona sin internet; el servidor solo lo usa para instalarse y actualizarse. Si el servidor no tiene internet, sigue [la guía sin internet](despliegue-iis-sin-internet.md). Sirve para Windows 10, Windows 11 y Windows Server; cuando un paso cambia en Server, se indica.

> La guía anterior, para servir solo las maquetas HTML (`maquetas/`), está en el historial de git.

## Antes de empezar

- **Windows 10 ya no recibe actualizaciones de seguridad** desde el 14 de octubre de 2025, salvo con soporte extendido (ESU) o en ediciones LTSC. Para el servidor definitivo conviene Windows Server o Windows 11.
- **IIS en Windows 10 y 11 atiende 10 peticiones a la vez;** las demás esperan en fila, no se rechazan. Cada pantalla del kiosco tarda entre 5 y 40 ms, así que alcanza para unas 200 personas usando kioscos en el mismo momento. Windows Server no tiene ese límite.
- **La base de datos va en un disco de la misma PC,** no en una carpeta de red.

### Qué descargar (en el servidor)

| Qué | De dónde | Archivo |
| --- | --- | --- |
| URL Rewrite 2.1 (x64) | <https://www.iis.net/downloads/microsoft/url-rewrite> | `rewrite_amd64_es-ES.msi` (o `en-US`) |
| Visual C++ Redistributable (x64), la versión más nueva | <https://aka.ms/vc14/vc_redist.x64.exe> | `vc_redist.x64.exe` |
| PHP 8.6, **x64 Non Thread Safe** | <https://windows.php.net/download/> | el `.zip` con `nts` y `x64` en el nombre |
| Git para Windows | <https://git-scm.com/download/win> | `Git-…-64-bit.exe` |
| Composer | <https://getcomposer.org/download/> | `Composer-Setup.exe` |

En desarrollo se usa PHP 8.6, así que conviene la misma. La mínima es 8.4: la librería que lee los Excel no acepta una anterior.

PHP 8.6 necesita Visual C++ **14.52 o más nuevo**. El enlace de la tabla siempre baja el más reciente; otros enlaces viejos (`vs/17`) instalan el 14.44, que no alcanza.

## 1. Preparar los archivos privados (en la PC de desarrollo)

El código llega al servidor con Git (paso 6), pero estos archivos **no están en el repositorio** porque son material interno del cliente. Cópialos a una USB desde la carpeta `kiosko` de tu proyecto, con estas mismas rutas. Se copian una sola vez: `git pull` nunca los toca.

| Archivo | Para qué |
| --- | --- |
| `storage/app/plantillas/evaluacion-desempeno.docx` | El Word de la evaluación de desempeño |
| `public/assets/carteles/banners/*` | Los banners de la cinta de avisos |
| `public/assets/logos/*.png` (cuando existan) | Los logos de IMSS, Infonavit y Fonacot en Cartas |

**No copies nunca** el `.env` ni `database/database.sqlite` de desarrollo: el servidor tiene los suyos y empieza con su propia base vacía.

## 2. Instalar IIS

En **PowerShell como administrador**:

```powershell
Enable-WindowsOptionalFeature -Online -All -FeatureName IIS-WebServerRole, IIS-WebServer, IIS-CommonHttpFeatures, IIS-DefaultDocument, IIS-StaticContent, IIS-HttpErrors, IIS-ApplicationDevelopment, IIS-CGI, IIS-Security, IIS-RequestFiltering, IIS-Performance, IIS-HttpCompressionStatic, IIS-WebServerManagementTools, IIS-ManagementConsole
```

También se puede hacer a mano en **Panel de control > Programas > Activar o desactivar las características de Windows > Internet Information Services**. La casilla importante es **Servicios World Wide Web > Características de desarrollo de aplicaciones > CGI**, que es lo que corre PHP. Marca también la **Consola de administración de IIS**.

**No instales "Publicación en WebDAV".** Bloquea los envíos del kiosco que usan PUT, PATCH o DELETE y se ve como error 405. Para revisarlo y quitarlo si estuviera:

```powershell
Get-WindowsOptionalFeature -Online -FeatureName IIS-WebDAV      # State debe decir Disabled
Disable-WindowsOptionalFeature -Online -FeatureName IIS-WebDAV  # solo si dice Enabled
```

En **Windows Server**:

```powershell
Install-WindowsFeature -Name Web-Server, Web-CGI, Web-Stat-Compression, Web-Mgmt-Console
```

Al terminar, abre `http://localhost` en esa PC: debe salir la página de bienvenida de IIS.

## 3. Instalar URL Rewrite y Visual C++

Doble clic en `rewrite_amd64_*.msi` y en `vc_redist.x64.exe`, y siguiente, siguiente. Si ya había un Visual C++ anterior, no hay que desinstalarlo: se actualiza encima. Si pide reiniciar la PC, reiníciala. Si el Administrador de IIS estaba abierto, ciérralo y vuelve a abrirlo.

## 4. Instalar PHP

PHP no trae instalador: se descomprime y se configura.

1. Crea la carpeta `C:\PHP` (no existe, hay que crearla). Clic derecho en el `.zip` de PHP > **Extraer todo…** > destino `C:\PHP`. Al abrir `C:\PHP` debes ver directo `php.exe`, `php-cgi.exe` y la carpeta `ext`. Si quedaron dentro de otra carpeta, muévelos a `C:\PHP`.
2. Saca una copia de `php.ini-production` y ponle a la copia el nombre `php.ini`. En PowerShell:
   ```powershell
   Copy-Item C:\PHP\php.ini-production C:\PHP\php.ini
   ```
   Abre `C:\PHP\php.ini` con el Bloc de notas. Que no quede como `php.ini.txt`.
3. Estas líneas ya vienen en el archivo con un `;` al inicio: quítale el `;`. Las que no estén, agrégalas al final.
   ```ini
   extension_dir = "ext"
   extension=fileinfo
   extension=mbstring
   extension=openssl
   extension=pdo_sqlite
   extension=sqlite3
   extension=zip
   opcache.enable=1
   date.timezone = America/Mexico_City
   memory_limit = 512M
   max_execution_time = 300
   upload_max_filesize = 20M
   post_max_size = 25M
   cgi.force_redirect = 0
   cgi.fix_pathinfo = 1
   fastcgi.impersonate = 1
   expose_php = Off
   ```
   No actives `zend_extension=opcache`: desde PHP 8.5 opcache ya viene integrado y esa línea da error. Solo hace falta con PHP 8.4.

   Los 20M son porque "Importar datos" acepta Excel de hasta 20 MB.
4. Agrega PHP al PATH, en PowerShell como administrador:
   ```powershell
   $p = [Environment]::GetEnvironmentVariable('Path', 'Machine')
   [Environment]::SetEnvironmentVariable('Path', "$p;C:\PHP", 'Machine')
   ```
5. Abre **otra** ventana de PowerShell y revisa:
   ```powershell
   php -v
   php -m
   ```
   En la lista de `php -m` deben aparecer: `fileinfo`, `mbstring`, `openssl`, `pdo_sqlite`, `sqlite3`, `zip` y `Zend OPcache`. No debe salir ningún `Warning`; si sale, búscalo en el paso 14.
6. Instala Git (`Git-…-64-bit.exe`, siguiente, siguiente con las opciones de fábrica).
7. Prueba que PHP pueda conectarse a internet de forma segura, antes de instalar Composer:
   ```powershell
   php -r "echo strlen(file_get_contents('https://getcomposer.org/versions'));"
   ```
   - **Si sale un número,** sigue con el punto 8.
   - **Si sale `certificate verify failed`,** PHP no reconoce el certificado (pasa en redes de empresa que revisan el tráfico). Dale los certificados en los que Windows ya confía. En PowerShell como administrador:
     ```powershell
     $pem = Get-ChildItem Cert:\LocalMachine\Root, Cert:\LocalMachine\CA | ForEach-Object {
       "-----BEGIN CERTIFICATE-----"
       [Convert]::ToBase64String($_.RawData, 'InsertLineBreaks')
       "-----END CERTIFICATE-----"
     }
     $pem | Set-Content C:\PHP\cacert.pem -Encoding Ascii
     ```
     Agrega al final de `C:\PHP\php.ini`, guarda y repite la prueba en otra ventana:
     ```ini
     openssl.cafile = "C:\PHP\cacert.pem"
     curl.cainfo = "C:\PHP\cacert.pem"
     ```
   - **Si sigue fallando,** no desactives la verificación de certificados. Sáltate el punto 8 y usa "Si Composer falla" del paso 6, o pide a TI el certificado raíz de la red.
8. Instala Composer con `Composer-Setup.exe`, no con los comandos `php -r` de su página. Cuando pregunte por PHP, elige `C:\PHP\php.exe`. Abre otra ventana de PowerShell y revisa:
   ```powershell
   git --version
   composer -V
   ```

## 5. Registrar PHP en IIS

En el **Administrador de IIS** (`inetmgr`):

1. Clic en el **nombre del servidor** (arriba a la izquierda) > **Asignaciones de controlador** (*Handler Mappings*) > **Agregar asignación de módulo…** (*Add Module Mapping*, a la derecha)
   - **Ruta de acceso de solicitudes** (*Request path*)**:** `*.php`
   - **Módulo** (*Module*)**:** `FastCgiModule`
   - **Ejecutable** (*Executable*)**:** `C:\PHP\php-cgi.exe` (escríbelo a mano)
   - **Nombre** (*Name*)**:** `PHP`
   - Acepta. Cuando pregunte si quieres crear una aplicación FastCGI, di **Sí**.
2. En el servidor, abre **Configuración de FastCGI** (*FastCGI Settings*) > doble clic en `C:\PHP\php-cgi.exe` y cambia:
   - **Tiempo de espera de actividad** (*Activity Timeout*)**:** `300`
   - **Tiempo de espera de solicitud** (*Request Timeout*)**:** `300`
   - **Máximo de solicitudes por instancia** (*Instance MaxRequests*)**:** `10000`
   - En **Variables de entorno** (*Environment Variables*), en esa misma ventana, clic en el botón `…` > **Agregar** (*Add*): `PHP_FCGI_MAX_REQUESTS` = `10000`

   Los 300 segundos son para que una importación grande no se corte. El valor de fábrica es de 30.

## 6. Bajar el proyecto y crear el sitio

1. En PowerShell como administrador, baja el proyecto y sus librerías:
   ```powershell
   git clone https://github.com/AlejandroChavezA/kioskoRH.git C:\inetpub\kioskoRH
   cd C:\inetpub\kioskoRH\kiosko
   composer install --no-dev --optimize-autoloader
   ```
   **Si Composer falla o no se pudo instalar,** no hace falta. Descarga las librerías ya listas desde el navegador: <https://github.com/AlejandroChavezA/kioskoRH/releases/download/vendor-2026-12-29/vendor-kiosko.zip>. Luego, en la misma ventana de PowerShell:
   ```powershell
   cd C:\inetpub\kioskoRH\kiosko
   if (Test-Path vendor) { Remove-Item vendor -Recurse -Force }
   Expand-Archive "$env:USERPROFILE\Downloads\vendor-kiosko.zip" -DestinationPath .
   ```
   Si el zip quedó en otra carpeta, cambia la ruta.

   **Comprueba las librerías antes de seguir.** Debe salir `True` y la versión de Laravel:
   ```powershell
   Test-Path vendor\autoload.php
   php artisan --version
   ```

   Luego copia los archivos privados de la USB (paso 1) a las mismas rutas dentro de `C:\inetpub\kioskoRH\kiosko`.

   Debe quedar `C:\inetpub\kioskoRH\kiosko\artisan`, `C:\inetpub\kioskoRH\kiosko\public\index.php`, etc. Lo demás del repositorio (`maquetas`, `docs`) no se publica: el sitio solo ve `kiosko\public`.
2. En PowerShell como administrador:
   ```powershell
   Import-Module WebAdministration

   # grupo de aplicaciones propio, sin .NET y sin apagarse por inactividad
   New-WebAppPool -Name KioskoRH
   Set-ItemProperty IIS:\AppPools\KioskoRH -Name managedRuntimeVersion -Value ''
   Set-ItemProperty IIS:\AppPools\KioskoRH -Name processModel.idleTimeout -Value ([TimeSpan]::Zero)

   # el sitio de fábrica ocupa el puerto 80: se apaga
   Stop-Website -Name 'Default Web Site'
   Set-ItemProperty 'IIS:\Sites\Default Web Site' -Name serverAutoStart -Value $false

   # el sitio apunta a la carpeta PUBLIC, nunca a C:\inetpub\kioskoRH\kiosko (ahí está el .env)
   New-Website -Name KioskoRH -PhysicalPath 'C:\inetpub\kioskoRH\kiosko\public' -ApplicationPool KioskoRH -Port 80

   # que PHP corra con la cuenta del grupo de aplicaciones (la que tiene los permisos del paso 7)
   Set-WebConfigurationProperty -PSPath 'MACHINE/WEBROOT/APPHOST' -Location 'KioskoRH' `
     -Filter 'system.webServer/security/authentication/anonymousAuthentication' -Name userName -Value ''
   ```

El archivo `public\web.config` ya viene en el proyecto. Manda las rutas (`/admin`, `/kiosko/api/...`) a Laravel, deja pasar los mensajes de error de Laravel tal cual, registra los tipos de archivo de las fuentes y las imágenes, y acepta archivos de hasta 25 MB.

Mejor que sea un sitio propio en la raíz (`http://servidor/`) y no una aplicación dentro de otro sitio.

## 7. Permisos de las carpetas

En PowerShell como administrador:

```powershell
$id = 'IIS AppPool\KioskoRH'
icacls C:\inetpub\kioskoRH\kiosko /grant "${id}:(OI)(CI)RX" /T /Q
foreach ($c in 'storage', 'bootstrap\cache', 'database') {
  icacls "C:\inetpub\kioskoRH\kiosko\$c" /grant "${id}:(OI)(CI)M" /T /Q
}
```

- `storage` guarda las sesiones, los logs y el caché de la prenómina.
- `bootstrap\cache` guarda la configuración ya preparada.
- `database` guarda la base. SQLite crea junto a ella los archivos `database.sqlite-wal` y `-shm`, por eso necesita permiso sobre toda la carpeta.

**Carpeta temporal de PHP.** Al subir un Excel, PHP lo guarda un momento en una carpeta temporal. La de Windows (`C:\Windows\TEMP`) no la puede leer la cuenta del kiosco, así que se le da una propia, cerrada a los demás usuarios porque el Excel trae los NSS:

```powershell
New-Item -ItemType Directory -Force C:\PHP\tmp
icacls C:\PHP\tmp /inheritance:r /grant "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "IIS AppPool\KioskoRH:(OI)(CI)M"
Add-Content C:\PHP\php.ini "`r`nupload_tmp_dir = `"C:\PHP\tmp`"`r`nsys_temp_dir = `"C:\PHP\tmp`""
iisreset
```

Corre el `Add-Content` una sola vez. Para comprobarlo, esto debe mostrar `C:\PHP\tmp | C:\PHP\tmp`:

```powershell
php -r "echo ini_get('upload_tmp_dir'), ' | ', sys_get_temp_dir();"
```

## 8. Configurar el `.env`

1. En `C:\inetpub\kioskoRH\kiosko`, copia `.env.example` como `.env` y ábrelo con el Bloc de notas.
2. Cambia o completa estas líneas:
   ```ini
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://IP-DEL-SERVIDOR

   # un archivo de log por día; se guardan 14 días
   LOG_STACK=daily

   SESSION_DRIVER=file

   # razón social y datos de la empresa para las cartas
   KIOSKO_CARTAS_EMPRESA="..."
   KIOSKO_CARTAS_DOMICILIO="..."
   KIOSKO_CARTAS_REG_IMSS=...
   KIOSKO_CARTAS_INFONAVIT=...
   KIOSKO_CARTAS_RFC=...

   # carpeta donde nómina deja el PDF de la prenómina
   KIOSKO_PRENOMINA_CARPETA=C:\Prenomina
   ```
3. **La carpeta de la prenómina:** lo más simple es una carpeta de este mismo servidor (`C:\Prenomina`) compartida en la red para que nómina deje ahí el PDF. Dale permiso de lectura al kiosco:
   ```powershell
   icacls C:\Prenomina /grant "IIS AppPool\KioskoRH:(OI)(CI)RX" /T /Q
   ```
   Una unidad mapeada (`Z:`) no funciona para IIS.
4. Crea el archivo vacío de la base:
   ```powershell
   New-Item C:\inetpub\kioskoRH\kiosko\database\database.sqlite -ItemType File
   ```

## 9. Comandos de instalación

En PowerShell como administrador. Primero comprueba que estén las librerías, el `.env` y el archivo de la base; los tres deben decir `True`:

```powershell
cd C:\inetpub\kioskoRH\kiosko
Test-Path vendor\autoload.php          # si dice False: paso 6
Test-Path .env                         # si dice False: paso 8
Test-Path database\database.sqlite     # si dice False: paso 8, punto 4
```

Luego corre estos comandos **uno por uno, no los pegues juntos**: el tercero hace preguntas y tomaría el siguiente comando como respuesta. Si uno marca error, no sigas con los demás.

1. La llave de cifrado de la instalación:
   ```powershell
   php artisan key:generate
   ```
2. Las tablas de la base:
   ```powershell
   php artisan migrate --force
   ```
3. El primer super admin del panel; la contraseña la escribe quien instala:
   ```powershell
   php artisan panel:super-admin
   ```
4. Deja lista la configuración, las rutas y las vistas:
   ```powershell
   php artisan optimize
   ```

**Cada vez que cambies el `.env`, vuelve a correr `php artisan optimize`.** Si no, el sistema sigue con la configuración anterior.

Para hacer pruebas antes de cargar datos reales, ve "Usuarios de prueba" en el paso 10.

## 10. Probar

1. En el servidor, abre `http://localhost/` (kiosco) y `http://localhost/admin` (panel). Entra al panel con el super admin.
2. En el panel, **Importar datos**: sube la plantilla y luego el Excel de saldos de vacaciones.
3. Desde otra PC de la red, abre `http://IP-DEL-SERVIDOR/` (la IP sale con `ipconfig`). La regla de firewall del puerto 80 se crea sola al instalar IIS. Si no abre, revisa que la red de esa PC esté como **Privada** y no como Pública.

### Usuarios de prueba (opcional)

Para probar el kiosco sin datos reales se pueden crear cinco empleados ficticios. **Solo antes de cargar empleados reales:** sus claves son públicas, están en el repositorio.

**Crearlos.** En PowerShell como administrador:

```powershell
cd C:\inetpub\kioskoRH\kiosko
git pull
php artisan optimize
php artisan kiosko:empleados-prueba
```

`git pull` baja la versión más reciente; sin eso, un servidor instalado antes puede no tener el comando.

Crea solo los empleados del kiosco. No toca los usuarios del panel: ahí entra con tu super admin. Si ya hay empleados reales, el comando se niega.

En el kiosco, el NSS es el mismo dígito 11 veces:

| Número | NSS | Para probar |
| --- | --- | --- |
| `111111` | `11111111111` | Empleado con 9,5 días de vacaciones |
| `222222` | `22222222222` | Empleado con medio día: permiso sin goce |
| `333333` | `33333333333` | Jefe de `111111`: aprueba sus solicitudes |
| `444444` | `44444444444` | Jefe de `222222` y `555555` |
| `555555` | `55555555555` | Perfil caseta |

**Quitarlos.** Se empieza con una base nueva, y así también se van las solicitudes de prueba. **Esto vacía el sistema: no lo hagas si ya hay empleados reales.**

```powershell
cd C:\inetpub\kioskoRH\kiosko
Stop-WebAppPool KioskoRH
Start-Sleep 5
New-Item -ItemType Directory -Force C:\Respaldos\pruebas
Move-Item database\database.sqlite* C:\Respaldos\pruebas
New-Item database\database.sqlite -ItemType File
php artisan migrate --force
Start-WebAppPool KioskoRH
```

Después vuelve a crear tu super admin, que también estaba en esa base:

```powershell
php artisan panel:super-admin
```

La base de pruebas queda guardada en `C:\Respaldos\pruebas`.

## 11. Las terminales del kiosco

En cada terminal táctil, crea un acceso directo de Microsoft Edge con:

```
"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk http://IP-DEL-SERVIDOR/ --edge-kiosk-type=fullscreen --no-first-run
```

Para que arranque solo, pon ese acceso directo en la carpeta de inicio (`shell:startup`) o usa **Acceso asignado**, el modo quiosco de Windows, desde **Configuración > Cuentas**.

## 12. Respaldo diario

1. Guarda esto como `C:\inetpub\respaldo-kiosko.ps1`. El destino debe ser **otro disco**.
   ```powershell
   $origen  = 'C:\inetpub\kioskoRH\kiosko'
   $raiz    = 'D:\Respaldos\KioskoRH'
   $destino = Join-Path $raiz (Get-Date -Format 'yyyy-MM-dd')
   New-Item -ItemType Directory -Force $destino | Out-Null

   # la base: los tres archivos juntos (database.sqlite, -wal y -shm)
   Copy-Item "$origen\database\database.sqlite*" $destino
   # el .env (tiene la llave de la instalación) y lo que se guarda en storage\app
   Copy-Item "$origen\.env" $destino
   Copy-Item "$origen\storage\app" "$destino\storage-app" -Recurse

   # se guardan 30 días
   Get-ChildItem $raiz -Directory | Where-Object { $_.CreationTime -lt (Get-Date).AddDays(-30) } | Remove-Item -Recurse -Force
   ```
2. Prográmalo todos los días a las 3 de la mañana, cuando nadie usa el kiosco. En el Símbolo del sistema como administrador:
   ```
   schtasks /create /tn "Respaldo Kiosko RH" /sc daily /st 03:00 /ru SYSTEM /tr "powershell -NoProfile -ExecutionPolicy Bypass -File C:\inetpub\respaldo-kiosko.ps1"
   ```

**Para restaurar,** detén el sitio, copia los archivos `database.sqlite*` del día que quieras a `C:\inetpub\kioskoRH\kiosko\database\` y vuelve a iniciar el sitio.

El `.env` del respaldo tiene la llave de la instalación y los datos de la empresa: guarda los respaldos donde solo entre TI.

## 13. Publicar una versión nueva

En PowerShell como administrador:

```powershell
cd C:\inetpub\kioskoRH\kiosko
php artisan down            # los kioscos muestran "en mantenimiento"
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan up
```

Si el servidor no tiene Composer, sáltate esa línea; solo cuando cambie `composer.lock` hay que publicar un zip nuevo de `vendor` y descomprimirlo como en el paso 6.

`git pull` trae lo que esté en la rama `main` del repositorio, así que corre esto solo cuando lo que hay ahí ya esté probado. No toca el `.env`, la base, `storage` ni los archivos privados, porque Git no los conoce. No edites archivos del proyecto directo en el servidor: `git pull` se negaría a actualizar (ver el paso 14).

## 14. Si algo falla

| Lo que se ve | Por qué pasa | Qué hacer |
| --- | --- | --- |
| Al importar el Excel: no puede leer `C:\Windows\TEMP` | PHP usa la carpeta temporal de Windows | Paso 7, "Carpeta temporal de PHP". Si sigue: `icacls C:\PHP\tmp /grant "IUSR:(OI)(CI)M"` |
| Error **500** después de un `git pull` | Faltan tablas nuevas en la base | `php artisan migrate --force` y `php artisan optimize` |
| `There are no commands defined in the "kiosko" namespace` | El servidor tiene una versión anterior del código | `git pull`, `php artisan optimize` y repite el comando |
| `git pull` dice `SSL certificate problem` | Git no reconoce el certificado de la red | `git config --global http.sslBackend schannel` y repite |
| `Failed opening required '…/vendor/autoload.php'` | Falta la carpeta `vendor` (las librerías) | Paso 6, "Si Composer falla" |
| `curl error 60` o `SSL certificate problem` en `composer install` | La red no deja que Composer descargue | Paso 6, "Si Composer falla" |
| `VCRUNTIME140.dll 14.44 is not compatible with this PHP build linked with 14.52` | Visual C++ es viejo para ese PHP | Instala <https://aka.ms/vc14/vc_redist.x64.exe>, reinicia y abre otra ventana de PowerShell |
| `Failed loading Zend extension 'opcache'` | PHP 8.5 y 8.6 ya lo traen integrado | En `php.ini` ponle `;` al inicio a `zend_extension=opcache` |
| `php` no se reconoce como comando | Falta en el PATH o la ventana es de antes | Paso 4, punto 4, y abre otra ventana de PowerShell |
| `certificate verify failed` | PHP no reconoce el certificado de la red | Paso 4, punto 7 |
| `Installer corrupt` al instalar Composer | El instalador no se descargó, casi siempre por el certificado | Paso 4, puntos 7 y 8 |
| Error **500.19** al abrir cualquier página | Falta URL Rewrite | Instálalo (paso 3) y reinicia IIS con `iisreset` |
| Se descarga `index.php` o se ve código | PHP no está registrado | Paso 5 |
| `/` abre pero `/admin` da **404** | El sitio no apunta a `public` o falta URL Rewrite | Pasos 3 y 6 |
| Error **405** al enviar o cancelar algo | Está instalado WebDAV | Desinstálalo (paso 2) |
| "Algo falló en el servidor" o página en blanco | Un error de Laravel | El detalle está en `storage\logs\laravel-AAAA-MM-DD.log` |
| "could not find driver" en el log | No está activo `pdo_sqlite` | Paso 4 y `iisreset` |
| "attempt to write a readonly database" | Sin permiso en `database\` | Paso 7 |
| La sesión se cierra sola o sale "La página se actualizó" | Sin permiso en `storage\` | Paso 7 |
| Un cambio en el `.env` no se nota | La configuración está guardada | `php artisan optimize` |
| La importación de un Excel grande se corta | Tiempos de espera | Pasos 4 (`max_execution_time`) y 5 (FastCGI) |
| La prenómina dice que no hay archivo | La carpeta no existe o no tiene permiso | Paso 8 |
| Git dice *detected dubious ownership* | La carpeta la creó otro usuario de Windows | `git config --global --add safe.directory C:/inetpub/kioskoRH` |
| `git pull` dice *untracked working tree files would be overwritten* | Un archivo que antes se copiaba a mano ya viene en el repositorio | Borra del servidor los archivos que nombra el mensaje y repite `git pull` |
| `git pull` dice *Your local changes would be overwritten* | Alguien editó un archivo del proyecto en el servidor | `git status` muestra cuál; `git checkout -- <archivo>` descarta ese cambio |
