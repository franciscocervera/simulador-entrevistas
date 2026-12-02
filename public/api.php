<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/OpenRouter.php';
require dirname(__DIR__) . '/src/Interview.php';
require dirname(__DIR__) . '/src/PdfReport.php';
set_time_limit(120);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'status') {
        sendJson(['ok' => true, 'data' => Interview::publicState()]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new ApiException('Método no permitido.', 405);
    }
    requireCsrf();
    $action = $_GET['action'] ?? '';
    if (!is_string($action)) throw new ApiException('Operación no válida.', 400);
    switch ($action) {
        case 'start':
            $payload = jsonBody();
            $name = $payload['name'] ?? '';
            $role = $payload['role'] ?? 'reparacion';
            if (!is_string($name) || !is_string($role)) throw new ApiException('Datos de inicio no válidos.', 422);
            new OpenRouter();
            session_regenerate_id(true);
            sendJson(['ok' => true, 'data' => Interview::start($name, $role)]);
        case 'reset':
            unset($_SESSION['interview']);
            session_regenerate_id(true);
            sendJson(['ok' => true, 'data' => ['status' => 'idle']]);
        case 'answer':
            $payload = jsonBody();
            $answer = $payload['answer'] ?? null;
            $method = $payload['method'] ?? 'text';
            $id = $payload['id'] ?? null;
            if (!is_string($answer) || !is_string($method) || !in_array($method, ['text', 'voice'], true) || !is_string($id)) {
                throw new ApiException('Respuesta no válida.', 422);
            }
            $current = Interview::getState()['current'] ?? null;
            if (!is_array($current) || !hash_equals($current['id'], $id)) {
                throw new ApiException('La pregunta ya no está disponible. Actualiza la página.', 409);
            }
            $data = Interview::answer($answer, $method, new OpenRouter());
            sendJson(['ok' => true, 'data' => $data]);
        case 'transcribe':
            $i = Interview::getState();
            if (($i['status'] ?? '') !== 'active') throw new ApiException('No hay una entrevista activa.', 409);
            if (!isset($_FILES['audio']) || !is_array($_FILES['audio'])) throw new ApiException('No se recibió audio.', 422);
            $file = $_FILES['audio'];
            if (!is_int($file['error'] ?? null) || !is_string($file['tmp_name'] ?? null) || !is_int($file['size'] ?? null)) throw new ApiException('Carga de audio no válida.', 422);
            if ($file['error'] !== UPLOAD_ERR_OK) throw new ApiException('No se pudo cargar el audio. Revisa el límite de carga del servidor.', 413);
            if (!is_uploaded_file($file['tmp_name']) || $file['size'] < 150 || $file['size'] > 10 * 1024 * 1024) {
                throw new ApiException('El audio debe tener entre 150 bytes y 10 MB.', 422);
            }
            $declared = $_POST['format'] ?? '';
            if (!is_string($declared)) throw new ApiException('Formato de audio no válido.', 422);
            $declared = strtolower(trim($declared));
            $allowed = ['webm', 'mp4', 'm4a', 'ogg', 'wav', 'mp3', 'aac'];
            if (!in_array($declared, $allowed, true)) throw new ApiException('Formato de audio no soportado.', 422);
            $bytes = file_get_contents($file['tmp_name']);
            if ($bytes === false) throw new ApiException('No se pudo leer el audio.', 422);
            $lang = ($i['current']['stage'] ?? '') === 'english' ? 'en' : 'es';
            $transcript = (new OpenRouter())->transcribe($bytes, $declared === 'mp4' ? 'm4a' : $declared, $lang);
            sendJson(['ok' => true, 'text' => $transcript]);
        case 'speech':
            $i = Interview::getState();
            $payload = jsonBody();
            if (($i['status'] ?? '') !== 'active' || !is_array($i['current'] ?? null) ||
                !is_string($payload['id'] ?? null) || !hash_equals($i['current']['id'], $payload['id'])) {
                throw new ApiException('La pregunta ya no está disponible.', 409);
            }
            $id = $i['current']['id'];
            $language = $i['current']['stage'] === 'english' ? 'en' : 'es';
            $cacheKey = 'female-mx-v1:' . $id;
            if (!isset($_SESSION['interview']['audio_cache'][$cacheKey])) {
                $_SESSION['interview']['audio_cache'][$cacheKey] = (new OpenRouter())->speech($i['current']['text'], $language);
            }
            $audio = $_SESSION['interview']['audio_cache'][$cacheKey];
            header('Content-Type: audio/mpeg');
            header('Content-Disposition: inline; filename="pregunta.mp3"');
            header('Content-Length: ' . strlen($audio));
            echo $audio;
            exit;
        case 'evaluate':
            $report = Interview::evaluate(new OpenRouter());
            sendJson(['ok' => true, 'data' => $report]);
        case 'report':
            $i = Interview::getState();
            if (($i['status'] ?? '') !== 'finished') throw new ApiException('El informe aún no está disponible.', 409);
            if (!is_array($i['assessment'] ?? null) || !isset($i['assessment']['result'], $i['assessment']['answer_reviews'], $i['assessment']['evidence'])) {
                Interview::evaluate(new OpenRouter());
                $i = Interview::getState();
            }
            $pdf = PdfReport::generate($i);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="informe-entrevista.pdf"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        default:
            throw new ApiException('Operación no encontrada.', 404);
    }
} catch (ApiException $e) {
    sendJson(['ok' => false, 'error' => $e->getMessage()], $e->httpStatus);
} catch (Throwable $e) {
    error_log('Interview API: ' . $e->getMessage());
    sendJson(['ok' => false, 'error' => 'Ocurrió un problema al procesar la solicitud. Inténtalo de nuevo.'], 500);
}
