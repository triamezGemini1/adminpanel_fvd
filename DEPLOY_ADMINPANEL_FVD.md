# Despliegue — adminpanel_fvd en laestaciondeldominohoy.com

**Servidor:** `public_html/adminpanel_fvd`  
**URL de acceso:** `https://laestaciondeldominohoy.com/adminpanel_fvd/public/`  
**Base de datos:** `mistorneos_fvd` (compartida con el portal `mistorneos_fvd`)

El portal público sigue en `https://laestaciondeldominohoy.com/mistorneos_fvd/public/`.  
Este panel administrativo vive en su propia carpeta y no reemplaza al portal.

---

## 1. Respaldo en Git (local)

```powershell
cd c:\wamp64\www\adminpanel_fvd
git status
git log -1
```

---

## 2. Generar paquete limpio (sin .env ni caché)

```powershell
php scripts/empaquetar_produccion.php
```

Se crea la carpeta **`PROD_MISTORNEOS/`**. Para ZIP:

```powershell
$fecha = Get-Date -Format "yyyyMMdd"
Compress-Archive -Path "dist\_staging\adminpanel_fvd" -DestinationPath "dist\adminpanel_fvd_produccion_$fecha.zip"
```

*(Copiar `PROD_MISTORNEOS` a `dist\_staging\adminpanel_fvd` antes de comprimir.)*

Subir **el contenido** de la carpeta empaquetada a:

```
public_html/adminpanel_fvd/
```

Estructura esperada:

```
public_html/adminpanel_fvd/
├── config/
├── lib/
├── modules/
├── public/          ← document root de la app
├── sql/
├── storage/
├── upload/
├── .env             ← crear en servidor (no subir desde Git)
└── ...
```

---

## 3. Configuración `.env` en producción

Copiar `.env.production.example` → `.env` en la raíz del proyecto en el servidor.

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://laestaciondeldominohoy.com/adminpanel_fvd
BASE_PATH=/adminpanel_fvd/public/
FORCE_HTTPS=true

FVD_ADMIN_ENABLED=true
FVD_INSTITUTIONAL_ONLY=true

DB_HOST=localhost
DB_DATABASE=mistorneos_fvd
DB_USERNAME=...
DB_PASSWORD="..."

SESSION_NAME=adminpanel_fvd_session
SESSION_COOKIE_DOMAIN=.laestaciondeldominohoy.com
CSRF_KEY=...32_caracteres...
APP_KEY=...64_caracteres...
```

**Importante:** `SESSION_NAME` distinto al del portal (`mistorneos_fvd_session`) para no mezclar sesiones en el mismo dominio.

Valores con espacios entre comillas: `MAIL_FROM_NAME="La Estacion del Domino"`

---

## 4. Permisos en el servidor

Tras extraer el ZIP, corregir permisos (error típico: `Permission denied` en `lib/`):

```text
Carpetas: 755
Archivos: 644
storage/   775
upload/    775
```

---

## 5. Migraciones SQL

Ejecutar en la BD `mistorneos_fvd` si aún no existen:

| Archivo | Descripción |
|---------|-------------|
| `sql/create_reportes_pago_asociacion.sql` | Pagos consolidados asociación |
| `sql/alter_reportes_pago_asociacion_tasa.sql` | Tasa BCV en pagos |
| `sql/create_gastos_torneo.sql` | Registro de egresos del torneo |
| `sql/alter_gastos_torneo_add_tipo.sql` | Columna `tipo` en gastos |

---

## 6. Comprobaciones post-despliegue

1. Login: `https://laestaciondeldominohoy.com/adminpanel_fvd/public/login.php`
2. Home: `.../public/index.php?page=home`
3. Panel → Supervisión (afiliaciones / carnets / traspasos)
4. Finanzas → Registro de gastos
5. `public/verificar_produccion.php` (diagnóstico rápido)

---

## 7. Desarrollo local (WAMP)

```
http://localhost/adminpanel_fvd/public/
```

Copiar `.env.example` → `.env` con `APP_URL=http://localhost/adminpanel_fvd` si hace falta.

---

## 8. Qué NO subir

- `.env`, `.env.local`, `.git/`
- `storage/cache/*`
- `PROD_MISTORNEOS/`, `dist/*.zip`
