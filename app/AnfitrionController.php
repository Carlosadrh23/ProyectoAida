<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

// ==========================================
// DATOS DE CONEXIÓN (InfinityFree)
// Cambia TU_CONTRASEÑA y XXX por los tuyos
// ==========================================
const DB_HOST = 'sql103.infinityfree.com';
const DB_USER = 'if0_43545952';
const DB_PASS = 'jxA2k5gAq2';
const DB_NAME = 'if0_43545952_homeaway';

try {

    $conexion = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conexion->set_charset("utf8mb4");

    // ======================================================
    // GET
    // ======================================================
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {

        // OBTENER UNA PROPIEDAD
        if (isset($_GET['id'])) {

            $id = intval($_GET['id']);

            $sql = "SELECT p.*, u.nombre AS nombre_anfitrion
                    FROM propiedades p
                    INNER JOIN usuarios u ON p.anfitrion_id = u.id
                    WHERE p.id = $id";

            $resultado = $conexion->query($sql);

            if ($resultado && $resultado->num_rows > 0) {

                echo json_encode([
                    "success" => true,
                    "propiedad" => $resultado->fetch_assoc()
                ]);

            } else {

                echo json_encode([
                    "success" => false,
                    "message" => "Propiedad no encontrada"
                ]);
            }

            exit;
        }

        // OBTENER TODAS LAS PROPIEDADES
        $sql = "SELECT p.*, u.nombre AS nombre_anfitrion
                FROM propiedades p
                INNER JOIN usuarios u ON p.anfitrion_id = u.id
                ORDER BY p.id DESC";

        $resultado = $conexion->query($sql);

        $propiedades = [];

        if ($resultado) {
            while ($fila = $resultado->fetch_assoc()) {
                $propiedades[] = $fila;
            }
        }

        echo json_encode([
            "success" => true,
            "propiedades" => $propiedades
        ]);

        exit;
    }

    // ======================================================
    // POST
    // ======================================================
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!isset($_SESSION['user_id'])) {

            echo json_encode([
                "success" => false,
                "message" => "Debes iniciar sesión"
            ]);

            exit;
        }

        $usuarioId = intval($_SESSION['user_id']);

        // ======================================================
        // ELIMINAR PROPIEDAD
        // ======================================================
        $input = file_get_contents("php://input");
        $data  = json_decode($input, true);

        if (isset($data['accion']) && $data['accion'] === 'eliminar') {

            $propiedadId = intval($data['id']);

            // Solo el dueño puede eliminar
            $dueno = $conexion->query(
                "SELECT id FROM propiedades
                 WHERE id = $propiedadId AND anfitrion_id = $usuarioId"
            );

            if (!$dueno || $dueno->num_rows === 0) {

                echo json_encode([
                    "success" => false,
                    "message" => "No tienes permiso para eliminar esta propiedad"
                ]);

                exit;
            }

            // Reservaciones de esta propiedad
            $resReservas = $conexion->query(
                "SELECT id, usuario_id FROM reservaciones
                 WHERE propiedad_id = $propiedadId"
            );

            $mensaje = $conexion->real_escape_string(
                '⚠️ El anfitrión ha eliminado esta propiedad. Tu reservación ha sido cancelada y recibirás un reembolso completo. Disculpa los inconvenientes.'
            );

            if ($resReservas && $resReservas->num_rows > 0) {

                while ($reserva = $resReservas->fetch_assoc()) {

                    $reservacionId = intval($reserva['id']);
                    $huespedId     = intval($reserva['usuario_id']);

                    // Mensaje automático al huésped
                    $conexion->query(
                        "INSERT INTO mensajes
                         (reservacion_id, emisor_id, receptor_id, mensaje, fecha)
                         VALUES ($reservacionId, $usuarioId, $huespedId, '$mensaje', NOW())"
                    );
                }
            }

            // Eliminar reservaciones de la propiedad
            $conexion->query("DELETE FROM reservaciones WHERE propiedad_id = $propiedadId");

            // Eliminar la propiedad
            if ($conexion->query(
                "DELETE FROM propiedades
                 WHERE id = $propiedadId AND anfitrion_id = $usuarioId"
            )) {

                echo json_encode([
                    "success" => true,
                    "message" => "Propiedad eliminada"
                ]);

            } else {

                echo json_encode([
                    "success" => false,
                    "message" => "Error al eliminar"
                ]);
            }

            exit;
        }

        // ======================================================
        // CREAR PROPIEDAD
        // ======================================================
        $tipoAlojamiento = trim($_POST['tipoAlojamiento'] ?? '');
        $direccion       = trim($_POST['direccion']       ?? '');
        $departamento    = trim($_POST['departamento']    ?? '');
        $zona            = trim($_POST['zona']            ?? '');
        $codigoPostal    = trim($_POST['codigoPostal']    ?? '');
        $ciudad          = trim($_POST['ciudad']          ?? '');
        $estado          = trim($_POST['estado']          ?? '');
        $precioNoche     = floatval($_POST['precioNoche'] ?? 0);
        $numeroNoches    = intval($_POST['numeroNoches']  ?? 1);
        $descripcion     = trim($_POST['descripcion']     ?? '');

        if ($tipoAlojamiento === '' || $direccion === '' || $ciudad === '' || $precioNoche <= 0) {

            echo json_encode([
                "success" => false,
                "message" => "Faltan datos de la propiedad"
            ]);

            exit;
        }

        // ---------- Imagen ----------
        $nombreImagen = "";

        if (isset($_FILES['imagenes']) && isset($_FILES['imagenes']['error'][0])
            && $_FILES['imagenes']['error'][0] === UPLOAD_ERR_OK) {

            $archivo   = $_FILES['imagenes'];
            $extension = strtolower(pathinfo($archivo['name'][0], PATHINFO_EXTENSION));
            $permitidas = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

            if (in_array($extension, $permitidas)) {

                $carpeta = __DIR__ . "/../assets/img/propiedades/";

                if (!is_dir($carpeta)) {
                    mkdir($carpeta, 0755, true);
                }

                $nombreImagen = uniqid() . "." . $extension;

                if (!move_uploaded_file($archivo['tmp_name'][0], $carpeta . $nombreImagen)) {
                    $nombreImagen = "";
                }
            }
        }

        // ---------- INSERT ----------
        $stmt = $conexion->prepare(
            "INSERT INTO propiedades (
                anfitrion_id,
                tipo_alojamiento,
                direccion,
                departamento_habitacion,
                zona,
                codigo_postal,
                ciudad,
                estado,
                precio_noche,
                numero_noches,
                descripcion,
                imagen_url,
                estado_publicacion,
                fecha_registro
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo', NOW())"
        );

        $stmt->bind_param(
            "isssssssdiss",
            $usuarioId,
            $tipoAlojamiento,
            $direccion,
            $departamento,
            $zona,
            $codigoPostal,
            $ciudad,
            $estado,
            $precioNoche,
            $numeroNoches,
            $descripcion,
            $nombreImagen
        );

        $stmt->execute();

        echo json_encode([
            "success" => true,
            "datos"   => [
                "tipo"      => $tipoAlojamiento,
                "direccion" => $direccion,
                "ciudad"    => $ciudad,
                "estado"    => $estado,
                "precio"    => $precioNoche,
                "noches"    => $numeroNoches,
                "imagenes"  => $nombreImagen ? 1 : 0
            ]
        ]);

        exit;
    }

} catch (Throwable $e) {

    // Cualquier error llega como JSON en lugar de un 500 vacío
    http_response_code(200);

    echo json_encode([
        "success" => false,
        "message" => "Error del servidor: " . $e->getMessage()
    ]);

    exit;
}
?>