# Doriasesor · AsesoríaBot UP

Plataforma web en PHP, MySQL y JavaScript para gestionar asesorías académicas y vincular cuentas con el bot de Telegram **@AsesoriaBotUP** en la Universidad Politécnica de San Luis Potosí (UPSLP).

## Características principales

- **Roles de usuario:** acceso diferenciado para **Alumno**, **Asesor** y **Administrador**.
- **Gestión de citas y horarios:** publicación de bloques semanales (con soporte para hora exacta preestablecida), vista de calendario semanal, reserva de citas, confirmación/rechazo y registro de asistencia.
- **Administración:** alta de cuentas, catálogo de materias, asignación de asesores a materias y exportación de reportes en CSV.
- **Integración con Telegram:** generación y regeneración manual de códigos de vinculación de un solo uso (`/vincular CODIGO`) con vencimiento en 10 minutos, webhook y recordatorios.

## Estructura del proyecto

```text
Doriasesor/
├── api/
│   ├── admin.php
│   ├── auth.php
│   ├── citas.php
│   ├── horarios.php
│   └── telegram_code.php
├── bot/
│   ├── recordatorios.php
│   └── webhook.php
├── config/
│   ├── config.example.php
│   ├── config.php
│   └── db.php
├── public/
│   └── index.html
├── sql/
│   └── database.sql
├── Dockerfile
├── index.php
└── README.md
