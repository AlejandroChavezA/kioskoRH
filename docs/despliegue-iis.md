# Montar el Kiosko RH en Windows Server (IIS)

Guía para publicar las maquetas (`maquetas/`) como página web en un servidor Windows de la intranet. Funciona sin internet: las fuentes y las imágenes vienen dentro de la carpeta.

## 1. Instalar IIS

**Opción A, con el Administrador del servidor (Server Manager):**

1. Abre el **Administrador del servidor** y entra a **Administrar > Agregar roles y características**.
2. Elige **Instalación basada en características o en roles** y selecciona tu servidor.
3. En **Roles de servidor**, marca **Servidor web (IIS)** y acepta las herramientas de administración.
4. En **Servicios de rol**, deja marcados **Documento predeterminado**, **Contenido estático** y **Errores HTTP**. Para la maqueta no hace falta nada más.
5. Instala. Al terminar, abre `http://localhost` en el servidor: debe salir la página de bienvenida de IIS.

**Opción B, con PowerShell como administrador:**

```powershell
Install-WindowsFeature -Name Web-Server, Web-Static-Content, Web-Default-Doc, Web-Http-Errors -IncludeManagementTools
```

En Windows 10 u 11 (no Server) se activa desde **Panel de control > Programas > Activar o desactivar las características de Windows > Internet Information Services**.

## 2. Copiar los archivos

Copia el contenido de `maquetas/` a una carpeta del servidor, por ejemplo `C:\inetpub\kiosko\`:

```
C:\inetpub\kiosko\
  kiosko.html
  admin.html
  web.config
  assets\fondo-visteon.jpg
  assets\fonts\roboto-latin.woff2
  assets\fonts\roboto-latin-italic.woff2
  assets\carteles\*.svg
```

`web.config` ya abre `kiosko.html` por defecto, registra los tipos `.woff2` y `.svg` y evita que el navegador guarde una versión vieja.

## 3. Crear el sitio en IIS

1. Abre el **Administrador de Internet Information Services (IIS)** (`inetmgr`).
2. Clic derecho en **Sitios > Agregar sitio web**.
   - **Nombre del sitio:** `KioskoRH`
   - **Ruta de acceso física:** `C:\inetpub\kiosko`
   - **Enlace:** HTTP, puerto `80` (o `8080` si el 80 ya está ocupado), nombre de host vacío.
3. Acepta. Si usas el puerto 80, detén antes el **Default Web Site** para que no choquen.

Otra opción es dejar el sitio predeterminado y agregar una **aplicación** llamada `kiosko` que apunte a la misma carpeta. Así queda en `http://servidor/kiosko/`.

PowerShell equivalente:

```powershell
Import-Module WebAdministration
Stop-Website -Name "Default Web Site"
New-Website -Name "KioskoRH" -PhysicalPath "C:\inetpub\kiosko" -Port 80
```

## 4. Abrir el puerto y probar desde otra PC

- Al instalar IIS, Windows habilita la regla de firewall **Servicios World Wide Web (tráfico HTTP entrante)** para el puerto 80. Si usas otro puerto:
  ```powershell
  New-NetFirewallRule -DisplayName "Kiosko RH 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -Action Allow
  ```
- Busca la IP del servidor con `ipconfig` y abre desde otra computadora de la red `http://IP-DEL-SERVIDOR/` (kiosco) y `http://IP-DEL-SERVIDOR/admin.html` (panel).

## 5. Dejar el kiosco en pantalla completa

En cada terminal táctil, crea un acceso directo de Microsoft Edge con:

```
"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk http://IP-DEL-SERVIDOR/ --edge-kiosk-type=fullscreen --no-first-run
```

Para que arranque solo, pon ese acceso directo en la carpeta de inicio (`shell:startup`) o configura **Acceso asignado** (modo quiosco de Windows) desde **Configuración > Cuentas**.

## 6. Carteles en la maqueta

En la maqueta, los carteles que RH sube en `admin.html` se guardan en el navegador (`localStorage`). Solo aparecen en el kiosco si se abre en el **mismo navegador y desde el mismo servidor**. Sirve para la demostración. En el sistema real, las imágenes se guardan en el servidor y todos los kioscos las leen de ahí.

## 7. Siguiente paso: la versión funcional

Cuando se conecte la base de datos, IIS sigue sirviendo el sitio y además ejecuta el backend:

| Stack | Cómo corre en IIS |
| --- | --- |
| ASP.NET Core | Nativo, con el **ASP.NET Core Hosting Bundle** |
| Laravel (PHP) | PHP por **FastCGI** más el módulo **URL Rewrite** |
| Django (Python) | **HttpPlatformHandler** o IIS como proxy inverso (**ARR** + URL Rewrite) |
| Node / Next.js | IIS como proxy inverso con **ARR** + URL Rewrite, y el proceso con un servicio de Windows |

La base de datos (SQL Server, PostgreSQL o MySQL) va en el mismo servidor o en uno de la red interna, sin salida a internet.
