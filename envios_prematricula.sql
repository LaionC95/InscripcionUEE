-- =====================================================================
--  InscripcionesUEE - envios_prematricula.sql
--  Registro de correos de prematrícula enviados por Economato
--  (abonos.php, perfil economato)
--
--  Ejecutar UNA vez antes de subir abonos.php.
--  Solo crea una tabla nueva; no modifica las tablas existentes.
-- =====================================================================

CREATE TABLE IF NOT EXISTS envios_prematricula (
    id              INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    estudiante_id   INT NOT NULL,
    periodo_id      INT NULL,
    destinatarios   VARCHAR(255) NULL     COMMENT 'Correos a los que se envió',
    resultado       VARCHAR(20)  NOT NULL COMMENT 'enviado | error | sin_correo',
    detalle         VARCHAR(500) NULL     COMMENT 'Motivo del error, si lo hubo',
    usuario_id      INT NULL,
    usuario_nombre  VARCHAR(150) NULL,
    fecha_envio     DATETIME NOT NULL,
    KEY idx_prem_estudiante (estudiante_id),
    KEY idx_prem_periodo_fecha (periodo_id, fecha_envio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Verificación:
-- SHOW COLUMNS FROM envios_prematricula;
