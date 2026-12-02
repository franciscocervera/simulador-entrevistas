<?php
declare(strict_types=1);

// Ejecutar con el servidor simulado: php -S 127.0.0.1:8765 tests/mock-openrouter.php
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/OpenRouter.php';
require dirname(__DIR__) . '/src/Interview.php';

function ensure(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$client = new OpenRouter();
$spanishAudio = $client->speech('¿Puedes describir una falla?', 'es');
$englishAudio = $client->speech('English interview question.', 'en');
ensure(str_starts_with($spanishAudio, 'ID3-ES') && strlen($spanishAudio) > 250, 'La voz mexicana no se seleccionó correctamente.');
ensure(str_starts_with($englishAudio, 'ID3-EN') && strlen($englishAudio) > 250, 'La voz inglesa no se seleccionó correctamente.');
$state = Interview::start('Participante');
ensure($state['core_total'] === 9 && $state['total'] === 12, 'El total de preguntas no coincide.');

$keywords = [
    ['falla crítica', 'recursos limitados'],
    ['desacuerdo', 'compañero'],
    ['cliente', 'resultado'],
    ['cambio inesperado', 'adaptarte'],
    ['iniciativa', 'beneficios'],
    ['problema técnico complejo', 'diagnóstico'],
    ['multímetro', 'cautín'],
    ['servidor', 'comprobaste'],
];
$questions = [];
for ($n = 0; $n < 8; $n++) {
    $q = $state['question'];
    ensure($q['index'] === $n, "Índice incorrecto en pregunta $n.");
    ensure($q['stage'] === ($n < 4 ? 'general' : 'technical'), "Etapa incorrecta en pregunta $n.");
    ensure(str_contains($q['text'], '¿') && str_contains($q['text'], '?'), "Pregunta $n sin interrogación.");
    foreach ($keywords[$n] as $keyword) {
        ensure(str_contains($q['text'], $keyword), "Falta '$keyword' en pregunta $n.");
    }
    ensure(!in_array($q['text'], $questions, true), 'Se repitió una pregunta en español.');
    $questions[] = $q['text'];
    $state = Interview::answer('La situación fue un proyecto de práctica; organicé la revisión y documenté el resultado.', 'text', $client);
}
ensure($state['question']['stage'] === 'offer' && $state['question']['index'] === 8, 'La oferta de inglés tiene una posición incorrecta.');

$state = Interview::answer('Quizás', 'text', $client);
ensure($state['question']['stage'] === 'offer' && count($state['turns']) === 8, 'La respuesta ambigua no debió contabilizarse.');
$state = Interview::answer('Sí', 'text', $client);
ensure($state['question']['text'] === 'Let’s continue in English. Can you describe a computer problem you have fixed and how you solved it?', 'Se modificó la primera pregunta en inglés.');
for ($index = 9; $index <= 11; $index++) {
    ensure($state['question']['stage'] === 'english' && $state['question']['index'] === $index, 'La numeración de inglés es incorrecta.');
    $state = Interview::answer('I can explain the problem and check the hardware.', 'text', $client);
}
ensure($state['status'] === 'finished', 'La entrevista no finalizó correctamente.');
ensure(count($state['turns']) === 12, 'El historial no contiene las 12 respuestas.');
$assessment = Interview::evaluate($client);
ensure(isset($assessment['competencies']['comunicacion']), 'La evaluación no incluye comunicación.');
ensure($assessment['english']['status'] === 'evaluado', 'El consentimiento para inglés no se respetó.');
ensure($assessment['result'] === 'no_acreditadas', 'Las respuestas generales no deben acreditar el puesto.');
ensure($assessment['evidence']['sufficient'] === 0, 'Una respuesta general se contabilizó como evidencia suficiente.');

$state = Interview::start('Sin inglés');
for ($n = 0; $n < 8; $n++) {
    $state = Interview::answer('Experiencia real: observé un problema, revisé sus causas y documenté lo que sucedió.', 'text', $client);
}
$state = Interview::answer('No', 'text', $client);
ensure($state['status'] === 'finished' && count($state['turns']) === 9, 'No terminó correctamente la sección sin inglés.');
$assessment = Interview::evaluate($client);
ensure($assessment['english']['status'] === 'no_evaluado', 'Se evaluó el inglés pese al rechazo.');
ensure($assessment['english']['level'] === 'No evaluado', 'Se asignó un nivel de inglés tras el rechazo.');

// Regresión: una respuesta concreta y siete vagas no acreditan competencias mínimas.
$cases = [
    'una_solida' => ['indexes' => [0], 'expected' => 'no_acreditadas', 'count' => 1],
    'parcial' => ['indexes' => [0, 1, 5, 7], 'expected' => 'parciales', 'count' => 4],
    'todas_solidas' => ['indexes' => range(0, 7), 'expected' => 'acreditadas', 'count' => 8],
];
foreach ($cases as $caseName => $case) {
    $state = Interview::start($caseName);
    for ($n = 0; $n < 8; $n++) {
        $answer = in_array($n, $case['indexes'], true)
            ? 'Realicé un diagnóstico específico: medí voltajes, revisé los componentes y comprobé el funcionamiento del servidor.'
            : 'No tengo detalles, pero lo resolví.';
        $state = Interview::answer($answer, 'text', $client);
    }
    Interview::answer('No', 'text', $client);
    $assessment = Interview::evaluate($client);
    ensure($assessment['result'] === $case['expected'], "Clasificación incorrecta en $caseName.");
    ensure($assessment['evidence']['sufficient'] === $case['count'], "Conteo incorrecto en $caseName.");
    ensure(count($assessment['answer_reviews']) === 8, "No se conservaron las evidencias en $caseName.");
    ensure($assessment['recommendation'] !== '', "Falta recomendación en $caseName.");
    ensure(Interview::evaluate($client) === $assessment, "La evaluación no se conservó en la sesión en $caseName.");
}

echo "Flujo y clasificación validados: evidencias vagas, parciales, completas e inglés opcional.\n";
