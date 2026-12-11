# Sistema de Inscripciones Escolares

Aplicación web para gestionar el proceso de admisión de una unidad educativa: desde la preinscripción en línea de la familia hasta la entrevista, la evaluación, la aprobación del cupo y el pago de la matrícula.

> **Nota:** esta es una versión de demostración. Los nombres, credenciales, imágenes y datos de contacto fueron reemplazados por valores de ejemplo.

## Qué resuelve

El proceso de admisión involucra a varias áreas de una institución. Este sistema las reúne en un solo lugar: cada área tiene su propio perfil y la familia puede registrarse y consultar su solicitud sin crear una cuenta.

## Funcionalidades

### Preinscripción en línea (pública)

- Asistente guiado de 7 pasos con seguimiento mediante un enlace propio de cada solicitud.
- Registro de uno o varios estudiantes por familia.
- Carga del comprobante de pago.
- Consentimiento informado de protección de datos en PDF.
- Reserva de la visita según los horarios y cupos publicados.
- Notificaciones por correo.

### Perfiles internos

| Perfil | Qué puede hacer |
|---|---|
| **Secretaría** | Registrar inscripciones, revisar, aceptar o rechazar preinscripciones, asignar cupos, agendar citas y notificar a los aprobados |
| **DECE** (consejería estudiantil) | Publicar horarios, atender y reagendar citas, registrar entrevistas y llenar la ficha acumulativa |
| **Académico** | Registrar evaluaciones, generar actas de compromiso y reportes de admisión |
| **Economato** | Revisar comprobantes, registrar abonos y enviar correos de prematrícula |
| **Directivo** | Dar la aprobación final y consultar estadísticas e históricos |

### Otras

- Gestión por períodos lectivos.
- Exportación de reportes a Excel.
- Creación de cuentas de estudiantes en Moodle.

## Flujo del proceso

```mermaid
flowchart LR
    A[Preinscripción en línea] --> B[Revisión del pago]
    B --> C[Aceptación en Secretaría]
    D[Inscripción presencial] --> E[Entrevista y evaluación]
    C --> E
    E --> F[Asignación de cupo]
    F --> G[Aprobación final]
    G --> H[Matrícula y abonos]
```

## Tecnologías

- **Backend:** PHP con PDO
- **Base de datos:** MySQL / MariaDB
- **Frontend:** HTML, JavaScript, Bootstrap 5 y Chart.js
- **Librerías:** PhpSpreadsheet (Excel), PHPMailer (correo), FPDF y FPDI (PDF)
- **Integración:** Moodle

## Aspectos técnicos destacados

- Contraseñas verificadas con `password_verify`.
- Protección CSRF en los formularios de preinscripción.
- Transacciones y bloqueo de filas (`FOR UPDATE`) para las operaciones críticas.
- Control de cupos por franja para evitar reservas duplicadas.
- Los fallos en el envío de correos de preinscripción no interrumpen el proceso.

## Instalación

### Requisitos

- PHP 7.4 o superior
- MySQL o MariaDB
- Composer
- Un servidor web (IIS o Apache)

### Pasos

1. Clona el repositorio en la carpeta de tu servidor web.

2. Instala las dependencias:

   ```bash
   composer install
   composer require setasign/fpdi
   ```

3. Crea la base de datos `inscripcion_uee`.

4. Reemplaza los valores de ejemplo:

   | Archivo | Qué configurar |
   |---|---|
   | `conexion.php` | Servidor, usuario y contraseña de MySQL |
   | `preinscripcion_correo_config.php` | Cuenta de correo SMTP |
   | `moodle_integracion.php` | Dirección, token y contraseña de Moodle |
   | `abonos.php` | Valores, cuentas bancarias y contacto |

   Otros archivos que envían correos también contienen sus propios datos SMTP. Búscalos por el texto `CAMBIAR_CLAVE`.

5. Abre `login.php` para el acceso interno o `preinscripcion.php` para el formulario público.

> **No subas tus contraseñas reales al repositorio.** Estos archivos no están excluidos en `.gitignore`.

### Limitación conocida

El repositorio **no incluye el esquema completo de la base de datos** ni las plantillas PDF, así que por ahora no se puede ejecutar de principio a fin. Los archivos `.sql` incluidos son complementos o consultas sobre una base ya existente.

## Estructura principal

```text
├── login.php                  Acceso de los perfiles internos
├── clases.php                 Lógica de usuarios y períodos
├── conexion.php               Conexión a la base de datos
├── preinscripcion*.php        Módulo público de preinscripción
├── secretaria_*.php           Perfil Secretaría
├── dece_*.php                 Perfil DECE
├── academico_*.php            Perfil Académico
├── economato_*.php            Perfil Economato
├── directivo_*.php            Perfil Directivo
├── informes*.php              Informes
├── exportar_*.php             Exportación a Excel
└── moodle_*.php               Integración con Moodle
```
