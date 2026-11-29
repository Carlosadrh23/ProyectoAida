<?php

// Los errores no se muestran en pantalla (rompen el JSON), solo se registran
ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/conexionController.php';
require_once __DIR__ . '/UserModel.php';

// Responde con JSON y termina
function responder(array $datos): void
{
    echo json_encode($datos);
    exit;
}

// Leer JSON del body, o $_POST si viene como formulario
$data = json_decode(file_get_contents('php://input'), true);
$data = is_array($data) ? $data : $_POST;

$accion = $data['accion'] ?? '';

// Subir foto usa $_FILES, no JSON
if (isset($_FILES['foto'])) {
    $accion = 'subir_foto';
}

$model = new UserModel();

switch ($accion) {

    // ==========================================
    // REGISTRO
    // ==========================================
    case 'registro':

        $nombre   = trim($data['nombre']   ?? '');
        $email    = trim($data['email']    ?? '');
        $password = $data['password']      ?? '';
        $telefono = trim($data['telefono'] ?? '');

        if ($nombre === '' || $email === '' || $password === '') {
            responder(['success' => false, 'message' => 'Faltan datos obligatorios']);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            responder(['success' => false, 'message' => 'Correo electrónico inválido']);
        }

        if ($telefono !== '' && !preg_match('/^\d{10}$/', $telefono)) {
            responder(['success' => false, 'message' => 'El teléfono debe tener 10 dígitos']);
        }

        $resultado = $model->registrarUsuario(
            $nombre,
            $email,
            $password,
            $telefono !== '' ? $telefono : null
        );

        if (!empty($resultado['success'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $resultado['user_id'];
            $_SESSION['nombre']  = $nombre;
            $_SESSION['email']   = $email;
            $_SESSION['foto']    = null;
        }

        responder($resultado);

    break;


    // ==========================================
    // LOGIN
    // ==========================================
    case 'login':

        $email    = trim($data['email'] ?? '');
        $password = $data['password']   ?? '';

        if ($email === '' || $password === '') {
            responder(['success' => false, 'message' => 'Faltan datos obligatorios']);
        }

        $resultado = $model->iniciarSesion($email, $password);

        if (!empty($resultado['success'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $resultado['usuario']['id'];
            $_SESSION['nombre']  = $resultado['usuario']['nombre'];
            $_SESSION['email']   = $resultado['usuario']['email'];
            $_SESSION['foto']    = $resultado['usuario']['foto'] ?? null;
        }

        responder($resultado);

    break;


    // ==========================================
    // OBTENER PERFIL
    // ==========================================
    case 'obtener_perfil':

        if (!isset($_SESSION['user_id'])) {
            responder(['success' => false, 'message' => 'No has iniciado sesión']);
        }

        try {
            $pdo  = (new conexionController())->getConexion();
            $stmt = $pdo->prepare(
                "SELECT id, nombre, email, fecha_registro, foto, telefono
                 FROM usuarios
                 WHERE id = ?"
            );
            $stmt->execute([intval($_SESSION['user_id'])]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($usuario) {
                responder(['success' => true, 'usuario' => $usuario]);
            }

            responder(['success' => false, 'message' => 'Usuario no encontrado']);

        } catch (PDOException $e) {
            error_log('obtener_perfil: ' . $e->getMessage());
            responder(['success' => false, 'message' => 'Error al obtener el perfil']);
        }

    break;


    // ==========================================
    // SUBIR FOTO
    // ==========================================
    case 'subir_foto':

        if (!isset($_SESSION['user_id'])) {
            responder(['success' => false, 'message' => 'No has iniciado sesión']);
        }

        if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            responder(['success' => false, 'message' => 'No se recibió la foto']);
        }

        $archivo = $_FILES['foto'];

        // Validar tamaño (máx. 5 MB)
        if ($archivo['size'] > 5 * 1024 * 1024) {
            responder(['success' => false, 'message' => 'La imagen no puede pesar más de 5MB']);
        }

        // Validar tipo real del archivo (no el que declara el navegador)
        $tiposPermitidos = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif'
        ];

        $finfo    = new finfo(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo->file($archivo['tmp_name']);

        if (!isset($tiposPermitidos[$mimeReal])) {
            responder(['success' => false, 'message' => 'Solo se permiten imágenes JPG, PNG, WEBP o GIF']);
        }

        $userId        = intval($_SESSION['user_id']);
        $extension     = $tiposPermitidos[$mimeReal];
        $nombreArchivo = 'usuario_' . $userId . '_' . time() . '.' . $extension;
        $carpeta       = __DIR__ . '/../assets/img/usuarios/';

        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }

        if (!move_uploaded_file($archivo['tmp_name'], $carpeta . $nombreArchivo)) {
            responder(['success' => false, 'message' => 'Error al guardar la imagen']);
        }

        try {
            $pdo  = (new conexionController())->getConexion();
            $stmt = $pdo->prepare("UPDATE usuarios SET foto = ? WHERE id = ?");
            $stmt->execute([$nombreArchivo, $userId]);

            $_SESSION['foto'] = $nombreArchivo;

            responder([
                'success' => true,
                'message' => 'Foto actualizada',
                'foto'    => $nombreArchivo
            ]);

        } catch (PDOException $e) {
            error_log('subir_foto: ' . $e->getMessage());
            responder(['success' => false, 'message' => 'Error al guardar en base de datos']);
        }

    break;


    // ==========================================
    // LOGOUT
    // ==========================================
    case 'logout':

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        responder(['success' => true, 'message' => 'Sesión cerrada correctamente']);

    break;


    // ==========================================
    // VERIFICAR SESIÓN
    // ==========================================
    case 'verificar_sesion':

        if (isset($_SESSION['user_id'])) {
            responder([
                'success'  => true,
                'logueado' => true,
                'usuario'  => [
                    'id'     => $_SESSION['user_id'],
                    'nombre' => $_SESSION['nombre'] ?? '',
                    'email'  => $_SESSION['email']  ?? '',
                    'foto'   => $_SESSION['foto']   ?? null
                ]
            ]);
        }

        responder(['success' => true, 'logueado' => false]);

    break;


    // ==========================================
    // ACCIÓN INVÁLIDA
    // ==========================================
    default:
        responder(['success' => false, 'message' => 'Acción inválida']);
}