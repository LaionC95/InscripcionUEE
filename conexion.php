<?php
// Conexión a la base de datos

class Database {
    private $host = "localhost";
    private $db_name = "inscripcion_uee";
    private $username = "usuario_bd";
    private $password = "CAMBIAR_CLAVE";
    public $conn;

    public function getConnection() {
        $this->conn = null;

        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            echo "Error de conexión: " . $exception->getMessage();
        }

        return $this->conn;
    }
}


?>