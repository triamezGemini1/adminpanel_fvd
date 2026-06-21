# Despliegue — adminpanel_fvd en laestaciondeldomino.com

**Servidor:** `html_public/adminpanel_fvd`  
**URL de acceso:** `https://laestaciondeldomino.com/adminpanel_fvd/public/`  
*(Ajuste `APP_URL` y `BASE_PATH` si el dominio o la carpeta pública difieren en cPanel.)*

---

## 1. Respaldo en Git (local)

```powershell
cd c:\wamp64\www\adminpanel_fvd
git status
git log -1
```

El commit de release debe estar en `main` antes de subir archivos.

---

## 2. Generar paquete limpio (sin .env ni caché)

```powershell
php scripts/empaquetar_produccion.php
```

Se crea la carpeta **`PROD_MISTORNEOS/`** con todo el proyecto listo para FTP.

Subir **el contenido** de `PROD_MISTORNEOS/` (no la carpeta contenedora) a:

```
html_public/adminpanel_fvd/
```

Estructura esperada en el servidor:

```
html_public/adminpanel_fvd/
├── config/
├── lib/
├── modules/
├── public/          ← Document root recomendado apuntando aquí
├── sql/
├── storage/
├── upload/
├── .env             ← crear en servidor (no subir desde Git)
└── ...
```

---

## 3. Configuración `.env` en producción

Copiar `.env.production.example` → `.env` en la raíz del proyecto en el servidor.

Valores mínimos para esta ruta:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://laestaciondeldomino.com/adminpanel_fvd
BASE_PATH=/adminpanel_fvd/public/
FORCE_HTTPS=true

DB_HOST=localhost
DB_DATABASE=mistorneos_fvd
DB_USERNAME=...
DB_PASSWORD=...

SESSION_NAME=mistorneos_fvd_session
CSRF_KEY=...32_caracteres_aleatorios...
```

Verificar que `config/bootstrap.php` cargue `.env` y use `config/config.production.php` cuando `APP_ENV=production`.

---

## 4. Migraciones SQL (ejecutar en phpMyAdmin o CLI)

En orden, si aún no existen en producción:

| Archivo | Descripción |
|---------|-------------|
| `sql/create_movimiento_torneo.sql` | Movimientos asociación (si falta) |
| `sql/create_reportes_pago_asociacion.sql` | Pagos consolidados asociación |
| `sql/alter_reportes_pago_asociacion_tasa.sql` | Tasa BCV en pagos |
| `sql/create_gastos_torneo.sql` | Registro de egresos del torneo |
| `sql/alter_gastos_torneo_add_tipo.sql` | Columna `tipo` en gastos |

Opcional (datos ya jugados):

```powershell
php scripts/backfill_verificar_participantes_torneos.php
php scripts/migrate_reportes_pago_asociacion.php
```

---

## 5. Permisos en el servidor

```text
storage/          755 (escritura PHP)
storage/cache/    755
storage/logs/     755
upload/           755
public/upload/    755
```

---

## 6. Comprobaciones post-despliegue

1. Login admin general: `/adminpanel_fvd/public/login.php`
2. Panel → Supervisión (afiliaciones / carnets / traspasos)
3. Finanzas → Registro de gastos y Resultado del evento
4. Generar ronda 1 en un torneo de prueba (verificación de participantes)
5. `public/verificar_produccion.php` (si existe) o revisar logs en `storage/logs/`

---

## 7. Qué NO subir

- `.env`, `.env.local`, `.git/`
- `storage/cache/*` (caché local, p. ej. tasa BCV)
- `PROD_MISTORNEOS/` (solo es copia de empaquetado)
- `_LEGACY_RAW/`, archivos `debug_*`, `test_*`

---

## 8. Rollback

Conservar copia ZIP del directorio anterior en el servidor antes de reemplazar.  
En Git local: `git checkout <commit_anterior>` y volver a empaquetar.
