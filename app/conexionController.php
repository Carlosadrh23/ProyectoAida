<?php

class conexionController {

    private $host     = 'sql103.infinityfree.com';
    private $dbname   = 'if0_43545952_homeaway';
    private $username = 'if0_43545952';
    private $password = 'XXX';   
    private $conexion;

    public function __construct() {

        try {

            $this->conexion = new PDO(
                "mysql:host={$this->host};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                ]
            );

        } catch (PDOException $e) {

            error_log('Error conexión BD: ' . $e->getMessage());

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Error de conexión a la base de datos'
            ]);
            exit;
        }
    }

    public function getConexion() {
        return $this->conexion;
    }
}
?>