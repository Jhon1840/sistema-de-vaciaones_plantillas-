# Gestión de Personal

Sistema en Laravel 13 y Filament 4 con PostgreSQL 18. El DBML de origen y sus migraciones se conservan.

## Desarrollo con Podman en Windows

1. Comprueba que Podman y su proveedor de Compose estén disponibles. Si la máquina existe y está detenida, ejecuta `podman machine start`.

   ```powershell
   podman machine list
   podman compose version
   ```

2. Crea el archivo local de configuración y construye la aplicación.

   ```powershell
   Copy-Item .env.example .env
   podman compose build app
   podman compose run --rm --no-deps app php artisan key:generate --show
   ```

   Copia la línea que empieza por `base64:` al valor de `APP_KEY` en `.env`. Conserva esa clave cuando conserves la base de datos. Para usar el entorno de demostración, fija `WORKFORCE_COMPANY_CODE=DEMO-IMPORT` en ese archivo. Si el puerto 8000 está ocupado, ajusta `APP_PORT`.

3. Inicia los servicios y aplica las migraciones.

   ```powershell
   podman compose up -d --wait
   podman compose exec app php artisan migrate
   ```

4. Si elegiste la demostración, carga los datos sintéticos.

   ```powershell
   podman compose exec app php artisan db:seed --class=WorkforceDemoSeeder
   ```

   Entra en [http://localhost:8000/admin](http://localhost:8000/admin), con el puerto que hayas configurado.

   | Cuenta local | Correo | Contraseña |
   | --- | --- | --- |
   | Administrador | `admin@example.test` | `password` |
   | Talento Humano | `talento@example.test` | `talento-demo-2026` |

   La semilla de demostración prepara dos empleados, sucursales, saldos iniciales y tipos de licencia. Para una instalación con datos propios, el registro público está deshabilitado y puedes crear el primer administrador con `podman compose exec app php artisan access:bootstrap correo@ejemplo.com --create`.

## Carga inicial de LATCO en producción

Monta estos Excel de forma privada y de solo lectura en `resources/excel` antes de ejecutar `php artisan migrate --force`:

- `EMPLEADOS LATCO.xlsx`
- `Saldo de vacaciones.xlsx`
- `PLANILLA DE SUELDOS DATA PLANA (1).xlsx`
- `FORMATO PLANILLA DE SUELDOS SEPTEIMBRE.xlsx`
- `HORARIO Y FERIADOS POR SUCURSAL.xlsx`

Con `APP_ENV=production`, `APP_DEBUG=false` y `WORKFORCE_COMPANY_CODE=LATCO`, las migraciones cargan el padrón, los saldos de apertura, el calendario por sucursal, el historial cerrado de septiembre y octubre de 2026 y la base de noviembre. Conserva `storage/app/private` en almacenamiento persistente para poder descargar ambos Excel originales.

Para agregar septiembre a una instalación existente, monta `resources/excel/FORMATO PLANILLA DE SUELDOS SEPTEIMBRE.xlsx` antes de ejecutar `php artisan migrate --force` con la nueva versión. El período queda cerrado y disponible en Planillas con los valores del archivo original.

El archivo `compose.yaml` está configurado para desarrollo local. En producción, usa las credenciales, la clave de aplicación y el almacenamiento del despliegue. Crea el primer administrador con `php artisan access:bootstrap correo@ejemplo.com --create`.

## Datos, calendario y pruebas

PostgreSQL y los archivos privados de importación tienen volúmenes propios. `podman compose down` detiene el proyecto y conserva los volúmenes.

Para cargar el catálogo de licencias en una empresa operativa existente, ejecuta `podman compose exec app php artisan db:seed --class=LeaveModuleSeeder`. Después de aplicar las migraciones, importa el Excel con la empresa operativa configurada y sus sucursales creadas. La importación vincula el horario semanal y los días no laborables con cada sucursal. `Entrada2` es el regreso del almuerzo. Las jornadas continuas no tienen segundo tramo.

```powershell
podman compose cp 'resources/excel/HORARIO Y FERIADOS POR SUCURSAL (1).xlsx' app:/tmp/leave-calendar.xlsx
podman compose exec app php artisan leave:calendar-import /tmp/leave-calendar.xlsx
```

En `/admin/leave`, Quien tiene el permiso de registrar licencias puede crear solicitudes que quedan aprobadas de inmediato con su cuenta como autorizador. Las vacaciones se descuentan al registrar la solicitud. La misma cuenta puede cancelarla desde el detalle si tiene el permiso de resolver y cancelar licencias y, si hubo un descuento de vacaciones, los días vuelven al saldo del empleado. Las solicitudes pendientes del flujo anterior aún se pueden resolver desde el detalle.

## Vacaciones por aniversario

La acreditación toma la fecha de ingreso y otorga 15 días hábiles al cumplir de 1 a 4 años, 20 al cumplir de 5 a 9 y 30 a partir de los 10 años cumplidos. Para un ingreso el 29 de febrero, el aniversario cae el 28 de febrero en años no bisiestos. La escala de referencia es el artículo 44 de la Ley General del Trabajo, modificado por el Decreto Supremo 17288.

El proceso acredita aniversarios a partir del 1 de noviembre de 2026. Si el empleado tiene saldo de apertura, solo acredita aniversarios posteriores a la fecha de ese saldo. El movimiento aparece en el historial de vacaciones.

Ejecuta `php artisan vacations:grant-anniversaries --dry-run` para ver los créditos pendientes. `php artisan vacations:grant-anniversaries` los aplica y se puede volver a ejecutar. En producción, el programador de Laravel debe ejecutar `php artisan schedule:run` cada minuto. La acreditación está programada a las 00:15, hora de Bolivia.

## Asistencia mensual

En `/admin/attendance` carga el Excel de marcaciones de un mes completo o indica una fecha de corte. El archivo debe incluir `ID_codEMP` (código de empleado), `Sucursal`, `Marcaciones` y `NvoEstado`. La vinculación con la ficha del empleado usa únicamente `ID_codEMP`. La columna `CI` puede quedar vacía u omitirse. Si el archivo incluye `Tipo`, se usa como clasificación corregida de la marca. Volver a cargar un mes recalcula las jornadas y conserva las correcciones manuales.

Importa primero el Excel de horarios y feriados para registrar las tolerancias de ambas entradas. Una entrada dentro de la tolerancia suma cero minutos. Si la supera, se cuentan todos los minutos desde la hora programada. Dos entradas tardías del mismo día cuentan como un solo día tarde. La tabla calcula un día de descuento por cada tres días tarde y permite consultar el detalle diario.

El módulo excluye del conteo de faltas los días no laborables y las licencias aprobadas de día completo. Las marcas incompletas, inconsistencias de CI y jornadas sin horario quedan para revisión. El permiso `attendance.edit` permite corregir una jornada desde el detalle del empleado. Se guarda el usuario y la fecha de la última edición, además de los valores anteriores y posteriores en la auditoría. Los permisos de consulta, edición e importación se administran en Accesos.

```powershell
podman compose exec app php artisan test
podman compose exec app composer ci:check
python scripts/generate_schema.py --check
```

La inicialización de PostgreSQL crea `repsol_test`. Las pruebas con base de datos exigen esa base y la mantienen separada de `repsol`.

## Planillas mensuales

En `/admin/payroll`, la empresa usa una sola carga inicial de planillas. La carga existente se conserva como historial. Cada mes se calcula desde las fichas de empleados, la asistencia y las novedades registradas. El porcentaje de antigüedad se calcula según los años cumplidos desde la fecha de ingreso hasta el último día del mes. Registra el RC-IVA y los demás ajustes del mes con `payroll.edit`.

En la grilla abierta, el total ganado, el total de descuentos y el líquido pagable se recalculan a partir de sus componentes. Las celdas editables permiten ajustes del mes según el origen del dato. Al borrar un ajuste vuelve el valor calculado o el dato de la ficha. El aporte AFP se calcula sobre el total ganado con una tasa del 12,71 % por defecto. En LATCO, los empleados con fórmulas especiales de la columna AE del Excel usan la tasa y los importes fijos de sus fórmulas. Desde la ficha del empleado se configura el tipo de anticipo y su importe habitual. La planilla permite ajustar ambos para el mes.

El permiso `payroll.close` habilita el cierre del mes actual y, hasta el día 5 inclusive en hora de Bolivia, el del mes anterior. Filament muestra la cobertura de asistencia y pide confirmación antes de fijar los importes. Cada fila de la lista de meses abre su grilla a pantalla completa. El permiso `payroll.report` habilita la descarga en Excel.

El permiso `payroll.reopen` habilita la reapertura de planillas cerradas o vencidas. Se exige un motivo y se registran el usuario, la fecha y el motivo en la auditoría. La planilla reabierta permite cambios y un nuevo cierre fuera del plazo ordinario. Cada cierre guarda su propia versión.
