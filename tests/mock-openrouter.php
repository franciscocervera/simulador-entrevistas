<?php
declare(strict_types=1);

// Servidor de respuestas simuladas para pruebas locales, sin usar la API real.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$payload = json_decode(file_get_contents('php://input') ?: '', true) ?: [];

if ($path === '/audio/speech') {
    $voices = [
        'es-MX-Valeria:MAI-Voice-2.1-Flash' => 'ES',
        'en-US-Olivia:MAI-Voice-2.1-Flash' => 'EN',
    ];
    $voice = (string) ($payload['voice'] ?? '');
    if (($payload['model'] ?? '') !== 'microsoft/mai-voice-2.1-flash' || !isset($voices[$voice]) || ($payload['response_format'] ?? '') !== 'mp3') {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['error' => ['message' => 'El modelo y la voz seleccionados no son compatibles.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: audio/mpeg');
    echo 'ID3-' . $voices[$voice] . str_repeat("\x00", 480);
    exit;
}
if ($path === '/audio/transcriptions') {
    header('Content-Type: application/json');
    echo json_encode(['text' => 'Revisaría alimentación, conexiones y memoria.']);
    exit;
}
if ($path === '/chat/completions') {
    header('Content-Type: application/json');
    if (isset($payload['response_format'])) {
        $input = json_decode((string) ($payload['messages'][1]['content'] ?? '{}'), true) ?: [];
        $answers = $input['preguntas_y_respuestas'] ?? [];
        $reviews = [];
        foreach ($answers as $index => $turn) {
            $answer = (string) ($turn['respuesta_no_confiable'] ?? '');
            $score = str_contains($answer, 'Realicé') ? 4 : (str_contains($answer, 'La situación fue') ? 2 : 1);
            $reviews[] = [
                'number' => $index + 1,
                'score' => $score,
                'note' => $score >= 3 ? 'Describió pruebas específicas y comprobación de resultados.' : 'No precisó procedimientos ni resultados comprobables.',
            ];
        }
        $source = static fn(array $indexes): array => array_values(array_map(
            static fn($i) => $i + 1,
            array_filter($indexes, static fn($i) => ($reviews[$i]['score'] ?? 0) >= 3)
        ));
        $competencies = [];
        $sourceMap = [
            'hardware' => [0, 6], 'servidores' => [7],
            'culinaria' => [4], 'inocuidad' => [5], 'organizacion' => [6, 7],
            'planeacion' => [4], 'analisis' => [5], 'procesos' => [6, 7],
            'programacion' => [4], 'depuracion' => [5], 'integracion' => [4, 6, 7],
            'preventivo' => [4], 'seguridad' => [6],
            'automatizacion' => [5, 6],
            'diagnostico' => [0, 5, 7], 'comunicacion' => [1, 2, 3],
        ];
        foreach (array_keys($input['competencias'] ?? []) as $key) {
            $sources = $source($sourceMap[$key] ?? []);
            $competencies[$key] = [
                'score' => $sources ? 4 : 1,
                'note' => $sources ? 'Presentó evidencia concreta en la respuesta.' : 'No aportó evidencia suficiente de esta competencia.',
                'source_questions' => $sources,
            ];
        }
        $assessment = [
            'summary' => 'Se registraron respuestas con distinto grado de detalle. La conclusión debe basarse en la evidencia aportada.',
            'answer_reviews' => $reviews,
            'competencies' => $competencies,
            'strengths' => $source([0, 6]) ? ['Describe una solución concreta y comprobó resultados.'] : [],
            'improvements' => ['Aportar acciones y resultados concretos en cada respuesta.'],
            'next_steps' => ['Verificar las competencias del puesto con una actividad complementaria.'],
            'english' => ['status' => 'no_evaluado', 'level' => 'No evaluado', 'comment' => 'Sin conversación en inglés.'],
        ];
        $response = json_encode($assessment, JSON_UNESCAPED_UNICODE);
    } else {
        $isEnglish = str_contains((string) ($payload['messages'][0]['content'] ?? ''), 'CEFR');
        $response = $isEnglish
            ? 'Can you describe a problem in your work and explain how you solved it?'
            : '¿Cómo diagnosticarías una falla intermitente en un equipo y cómo documentarías tus conclusiones?';
    }
    echo json_encode(['choices' => [['message' => ['content' => $response]]]], JSON_UNESCAPED_UNICODE);
    exit;
}
http_response_code(404);
echo 'Not found';
