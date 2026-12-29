# Publicar el Kiosko RH en IIS (Windows)

Esta guía deja el sistema en una PC o servidor Windows de la intranet:

- **Kiosco:** `http://IP-DEL-SERVIDOR/`
- **Panel de administración:** `http://IP-DEL-SERVIDOR/admin`

El sistema funciona sin internet. Para instalarlo y actualizarlo hay dos caminos (paso 1): si el servidor tiene internet, baja el código directo del repositorio con Git; si no, todo se lleva en una USB. Sirve para Windows 10, Windows 11 y Windows Server; cuando un paso cambia en Server, se indica.

> La guía anterior, para servir solo las maquetas HTML (`maquetas/`), está en el historial de git.

## Antes de empezar

- **Windows 10 ya no recibe actualizaciones de seguridad** desde el 14 de octubre de 2025, salvo con soporte extendido (ESU) o en ediciones LTSC. Para el servidor definitivo conviene Windows Server o Windows 11.
- **IIS en Windows 10 y 11 atiende 10 peticiones a la vez;** las demás esperan en fila, no se rechazan. Cada pantalla del kiosco tarda entre 5 y 40 ms, así que alcanza para unas 200 personas usando kioscos en el mismo momento. Windows Server no tiene ese límite.
- **La base de datos va en un disco de la misma PC,** no en una carpeta de red.

### Qué descargar (en una PC con internet)

| Qué | De dónde | Archivo |
| --- | --- | --- |
| URL Rewrite 2.1 (x64) | <https://www.iis.net/downloads/microsoft/url-rewrite> | `rewrite_amd64_es-ES.msi` (o `en-US`) |
| Visual C++ Redistributable 2015–2022 (x64) | <https://aka.ms/vs/17/release/vc_redist.x64.exe> | `vc_redist.x64.exe` |
| PHP 8.3 o más nuevo, **x64 Non Thread Safe** | <https://windows.php.net/download/> | el `.zip` que dice *VS16/VS17 x64 Non Thread Safe* |
| Git para Windows (solo camino A) | <https://git-scm.com/download/win> | `Git-…-64-bit.exe` |
| Composer (solo camino A) | <https://getcomposer.org/download/> | `Composer-Setup.exe` |

Lo ideal es la misma versión de PHP que se usa en desarrollo (`php -v`). Laravel 13 necesita 8.3 o más nueva.

## 1. Cómo llega el proyecto al servidor

Hay dos caminos. En los dos, el proyecto queda en `C:\inetpub\kioskoRH\kiosko`.

- **A. El servidor tiene internet (recomendado).** El servidor baja el código directo del repositorio con Git (paso 6) y cada versión nueva llega con `git pull` (paso 13). En la PC de desarrollo solo prepara una USB con los archivos privados de la tabla de abajo; se copian una sola vez.
- **B. El servidor no tiene internet.** Se prepara una copia limpia en la PC de desarrollo y se lleva completa en una USB (pasos de abajo).

En ningún camino viajan el `.env` ni `database/database.sqlite` de desarrollo: el servidor tiene los suyos y empieza con su propia base vacía.

### Camino B: copia limpia en una USB

1. Haz commit de lo que se va a publicar y saca una copia limpia del repositorio. Así no viajan la base de datos de desarrollo, el `.env`, los logs ni las capturas de prueba:
   ```bash
   git clone /ruta/a/kioskoRH kioskoRH-publicar
   cd kioskoRH-publicar/kiosko
   composer install --no-dev --optimize-autoloader
   ```
   Si en esa PC no corre Composer, copia la carpeta `vendor/` de tu proyecto de desarrollo dentro de `kioskoRH-publicar/kiosko/`. Funciona igual; solo trae además las herramientas de desarrollo.

2. Agrega los archivos que **no están en el repo** porque son material interno del cliente. En el camino A son los únicos que van en la USB, con estas mismas rutas:

   | Archivo | Para qué |
   | --- | --- |
   | `storage/app/plantillas/evaluacion-desempeno.docx` | El Word de la evaluación de desempeño |
   | `public/assets/membrete/logo.svg` y `pie.svg` | El membrete de las cartas |
   | `public/assets/carteles/banners/*` | Los banners de la cinta de avisos |
   | `public/assets/logos/*.png` (cuando existan) | Los logos de IMSS, Infonavit y Fonacot en Cartas |

3. **No copies nunca** el `.env` ni `database/database.sqlite` de desarrollo.

4. Lleva la carpeta `kiosko/` completa en la USB.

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

Doble clic en `rewrite_amd64_*.msi` y en `vc_redist.x64.exe`, y siguiente, siguiente. Si el Administrador de IIS estaba abierto, ciérralo y vuelve a abrirlo.

## 4. Instalar PHP

1. Descomprime el `.zip` de PHP en `C:\PHP`. Debe quedar `C:\PHP\php-cgi.exe`.
2. Copia `C:\PHP\php.ini-production` como `C:\PHP\php.ini` y ábrelo con el Bloc de notas.
3. Estas líneas ya vienen en el archivo con un `;` al inicio: quítale el `;`. Las que no estén, agrégalas al final.
   ```ini
   extension_dir = "ext"
   extension=fileinfo
   extension=mbstring
   extension=openssl
   extension=pdo_sqlite
   extension=sqlite3
   extension=zip
   zend_extension=opcache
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
   En la lista de `php -m` deben aparecer: `fileinfo`, `mbstring`, `openssl`, `pdo_sqlite`, `sqlite3`, `zip` y `Zend OPcache`.
6. **Solo camino A:** instala Git (`Git-…-64-bit.exe`, siguiente, siguiente con las opciones de fábrica) y Composer (`Composer-Setup.exe`; cuando pregunte por PHP, elige `C:\PHP\php.exe`). Abre otra ventana de PowerShell y revisa:
   ```powershell
   git --version
   composer -V
   ```

## 5. Registrar PHP en IIS

En el **Administrador de IIS** (`inetmgr`):

1. Clic en el **nombre del servidor** (arriba a la izquierda) > **Asignaciones de controlador** > **Agregar asignación de módulo…**
   - **Ruta de acceso de solicitudes:** `*.php`
   - **Módulo:** `FastCgiModule`
   - **Ejecutable:** `C:\PHP\php-cgi.exe`
   - **Nombre:** `PHP`
   - Acepta. Cuando pregunte si quieres crear una aplicación FastCGI, di **Sí**.
2. En el servidor, abre **Configuración de FastCGI** > doble clic en `C:\PHP\php-cgi.exe` y cambia:
   - **Tiempo de espera de actividad:** `300`
   - **Tiempo de espera de solicitud:** `300`
   - **Máximo de solicitudes por instancia:** `10000`
   - En **Variables de entorno** agrega `PHP_FCGI_MAX_REQUESTS` = `10000`

   Los 300 segundos son para que una importación grande no se corte. El valor de fábrica es de 30.

## 6. Copiar el proyecto y crear el sitio

1. Pon el proyecto en `C:\inetpub\kioskoRH\kiosko`:
   - **Camino A**, en PowerShell como administrador:
     ```powershell
     git clone https://github.com/AlejandroChavezA/kioskoRH.git C:\inetpub\kioskoRH
     cd C:\inetpub\kioskoRH\kiosko
     composer install --no-dev --optimize-autoloader
     ```
     Luego copia los archivos privados de la USB (paso 1) a las mismas rutas dentro de `C:\inetpub\kioskoRH\kiosko`.
   - **Camino B:** crea la carpeta `C:\inetpub\kioskoRH` y copia ahí la carpeta `kiosko` de la USB.

   En los dos casos debe quedar `C:\inetpub\kioskoRH\kiosko\artisan`, `C:\inetpub\kioskoRH\kiosko\public\index.php`, etc. Lo demás del repositorio (`maquetas`, `docs`) no se publica: el sitio solo ve `kiosko\public`.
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

En PowerShell, dentro de `C:\inetpub\kioskoRH\kiosko`:

```powershell
php artisan key:generate          # llave de cifrado de la instalación
php artisan migrate --force       # crea las tablas
php artisan panel:super-admin     # el primer super admin; la contraseña la escribe quien instala
php artisan optimize              # deja lista la configuración, las rutas y las vistas
```

**Cada vez que cambies el `.env`, vuelve a correr `php artisan optimize`.** Si no, el sistema sigue con la configuración anterior.

No corras `UsuarioPruebaSeeder`: los usuarios de prueba son solo para desarrollo, y en producción el comando se niega a correr.

## 10. Probar

1. En el servidor, abre `http://localhost/` (kiosco) y `http://localhost/admin` (panel). Entra al panel con el super admin.
2. En el panel, **Importar datos**: sube la plantilla y luego el Excel de saldos de vacaciones.
3. Desde otra PC de la red, abre `http://IP-DEL-SERVIDOR/` (la IP sale con `ipconfig`). La regla de firewall del puerto 80 se crea sola al instalar IIS. Si no abre, revisa que la red de esa PC esté como **Privada** y no como Pública.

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

**Camino A (con Git).** En PowerShell como administrador:

```powershell
cd C:\inetpub\kioskoRH\kiosko
php artisan down            # los kioscos muestran "en mantenimiento"
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan up
```

`git pull` trae lo que esté en la rama `main` del repositorio, así que corre esto solo cuando lo que hay ahí ya esté probado. No toca el `.env`, la base, `storage` ni los archivos privados, porque Git no los conoce. No edites archivos del proyecto directo en el servidor: `git pull` se negaría a actualizar (ver el paso 14).

**Camino B (con USB).** Prepara la carpeta como en el paso 1 y, en el servidor:

```powershell
cd C:\inetpub\kioskoRH\kiosko
php artisan down            # los kioscos muestran "en mantenimiento"
```

Copia encima los archivos nuevos **menos** `.env`, `database\` y `storage\`. Luego:

```powershell
php artisan migrate --force
php artisan optimize
php artisan up
```

## 14. Si algo falla

| Lo que se ve | Por qué pasa | Qué hacer |
| --- | --- | --- |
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
| `git pull` dice *Your local changes would be overwritten* | Alguien editó un archivo del proyecto en el servidor | `git status` muestra cuál; `git checkout -- <archivo>` descarta ese cambio |
