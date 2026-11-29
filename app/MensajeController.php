<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

// ==========================================
// DATOS DE CONEXIÓN (InfinityFree)
// Pon aquí tu contraseña (cámbiala en el panel, ya estuvo expuesta)
// ==========================================
const DB_HOST = 'sql103.infinityfree.com';
const DB_USER = 'if0_43545952';
const DB_PASS = 'TU_CONTRASEÑA';
const DB_NAME = 'if0_43545952_homeaway';

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conexion->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión']);
    exit;
}

$conexion->set_charset("utf8mb4");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Debes iniciar sesión']);
    exit;
}

$usuarioId = intval($_SESSION['user_id']);

// ============================================
// POST — Enviar mensaje
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $data       = json_decode(file_get_contents('php://input'), true);
    $receptorId = intval($data['receptor_id'] ?? 0);
    $mensaje    = trim($data['mensaje'] ?? '');

    if ($receptorId <= 0 || $mensaje === '') {
        echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
        exit;
    }

    if ($receptorId === $usuarioId) {
        echo json_encode(['success' => false, 'message' => 'No puedes enviarte mensajes a ti mismo']);
        exit;
    }

    $stmt = $conexion->prepare(
        "INSERT INTO mensajes (emisor_id, receptor_id, mensaje, fecha, leido)
         VALUES (?, ?, ?, NOW(), 0)"
    );
    $stmt->bind_param("iis", $usuarioId, $receptorId, $mensaje);

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'mensaje' => [
                'id'          => $conexion->insert_id,
                'emisor_id'   => $usuarioId,
                'receptor_id' => $receptorId,
                'mensaje'     => $mensaje,
                'fecha'       => date('Y-m-d H:i:s'),
                'leido'       => 0
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => $conexion->error]);
    }

    exit;
}

// ============================================
// GET
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $accion = $_GET['accion'] ?? '';

    // ---------- CONVERSACIÓN CON OTRO USUARIO ----------
    if ($accion === 'conversacion') {

        $conId = intval($_GET['con'] ?? 0);

        if ($conId <= 0) {
            echo json_encode(['success' => false, 'message' => 'Usuario inválido']);
            exit;
        }

        // Marcar como leídos
        $conexion->query(
            "UPDATE mensajes SET leido = 1
             WHERE receptor_id = $usuarioId AND emisor_id = $conId AND leido = 0"
        );

        // Obtener mensajes
        $sql = "SELECT m.*,
                       u.nombre AS emisor_nombre,
                       u.foto   AS emisor_foto
                FROM mensajes m
                INNER JOIN usuarios u ON m.emisor_id = u.id
                WHERE (m.emisor_id = $usuarioId AND m.receptor_id = $conId)
                   OR (m.emisor_id = $conId    AND m.receptor_id = $usuarioId)
                ORDER BY m.fecha ASC, m.id ASC";

        $resultado = $conexion->query($sql);
        $mensajes  = [];

        if ($resultado) {
            while ($fila = $resultado->fetch_assoc()) {
                $mensajes[] = [
                    'id'            => $fila['id'],
                    'emisor_id'     => $fila['emisor_id'],
                    'receptor_id'   => $fila['receptor_id'],
                    'mensaje'       => $fila['mensaje'],
                    'fecha'         => $fila['fecha'],
                    'leido'         => $fila['leido'],
                    'emisor_nombre' => $fila['emisor_nombre'],
                    'emisor_foto'   => $fila['emisor_foto']
                ];
            }
        }

        // Datos del otro usuario
        $resOtro     = $conexion->query("SELECT id, nombre, foto FROM usuarios WHERE id = $conId");
        $otroUsuario = $resOtro ? $resOtro->fetch_assoc() : null;

        // ¿El otro es anfitrión de alguna propiedad que yo reservé?
        $sqlRol = "SELECT COUNT(*) AS total
                   FROM reservaciones r
                   INNER JOIN propiedades p ON r.propiedad_id = p.id
                   WHERE r.usuario_id = $usuarioId
                     AND p.anfitrion_id = $conId";

        $resRol            = $conexion->query($sqlRol);
        $filaRol           = $resRol ? $resRol->fetch_assoc() : ['total' => 0];
        $esAnfitrionElOtro = $filaRol['total'] > 0;

        echo json_encode([
            'success'              => true,
            'mensajes'             => $mensajes,
            'otro_usuario'         => $otroUsuario,
            'usuario_id'           => $usuarioId,
            'es_anfitrion_el_otro' => $esAnfitrionElOtro
        ]);

        exit;
    }

    // ---------- LISTA DE CONVERSACIONES ----------
    if ($accion === 'lista') {

        $sql = "SELECT t.otro_id,
                       u.nombre AS otro_nombre,
                       u.foto   AS otro_foto,
                       t.ultima_fecha,
                       t.no_leidos,
                       (SELECT m2.mensaje FROM mensajes m2
                        WHERE (m2.emisor_id = $usuarioId AND m2.receptor_id = t.otro_id)
                           OR (m2.emisor_id = t.otro_id  AND m2.receptor_id = $usuarioId)
                        ORDER BY m2.fecha DESC, m2.id DESC LIMIT 1) AS ultimo_mensaje
                FROM (
                    SELECT CASE WHEN emisor_id = $usuarioId THEN receptor_id ELSE emisor_id END AS otro_id,
                           MAX(fecha) AS ultima_fecha,
                           SUM(CASE WHEN receptor_id = $usuarioId AND leido = 0 THEN 1 ELSE 0 END) AS no_leidos
                    FROM mensajes
                    WHERE emisor_id = $usuarioId OR receptor_id = $usuarioId
                    GROUP BY otro_id
                ) t
                INNER JOIN usuarios u ON u.id = t.otro_id
                ORDER BY t.ultima_fecha DESC";

        $resultado      = $conexion->query($sql);
        $conversaciones = [];

        if ($resultado) {
            while ($fila = $resultado->fetch_assoc()) {
                $conversaciones[] = $fila;
            }
        } else {
            echo json_encode(['success' => false, 'message' => $conexion->error]);
            exit;
        }

        echo json_encode(['success' => true, 'conversaciones' => $conversaciones]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Acción no válida']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Método no permitido']);
?>