<?php
declare(strict_types=1);

// Ejecutar con el servicio simulado de OpenRouter.
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/OpenRouter.php';
require dirname(__DIR__) . '/src/Interview.php';
require dirname(__DIR__) . '/src/PdfReport.php';

function verify(bool $ok, string $detail): void
{
    if (!$ok) throw new RuntimeException($detail);
}

$expectedRoles = ['reparacion', 'gastronomia', 'administracion', 'programador', 'mantenimiento', 'mecatronica'];
$profiles = Interview::profiles();
verify(array_column($profiles, 'id') === $expectedRoles, 'Los seis perfiles no coinciden con la configuración solicitada.');
$client = new OpenRouter();
$shared = null;
$specialized = [];
$repairOriginal = [
    'falla crítica', 'desacuerdo importante', 'cliente o usuario molesto', 'cambio inesperado',
    'oportunidad de mejora técnica', 'problema técnico complejo', 'multímetro, cautín', 'computadora, servidor',
];
$expectedSpecialized = [
    'gastronomia' => ['preparaste un platillo', 'contaminación cruzada', 'varios alimentos o pedidos', 'falta de ingredientes'],
    'administracion' => ['organizaste actividades', 'costos, presupuestos', 'proceso administrativo', 'supervisar entregas'],
    'programador' => ['programa, aplicación', 'error complicado', 'mejorar código', 'bases de datos, APIs'],
    'mantenimiento' => ['mantenimiento preventivo', 'falla mecánica o eléctrica', 'riesgos para las personas', 'priorizar reparaciones'],
    'mecatronica' => ['componentes mecánicos', 'sensores, motores', 'microcontrolador, PLC', 'sistema electromecánico'],
];
$firstEnglish = [
    'reparacion' => 'computer problem',
    'gastronomia' => 'a dish',
    'administracion' => 'task or project',
    'programador' => 'a program',
    'mantenimiento' => 'a machine',
    'mecatronica' => 'sensors or motors',
];
foreach ($profiles as $profile) {
    $role = $profile['id'];
    $state = Interview::start('Evaluación ' . $role, $role);
    verify($state['role'] === $role && $state['role_title'] === $profile['title'], "Perfil no registrado: $role");
    verify($state['total'] === 12 && $state['core_total'] === 9, "Total inesperado: $role");
    $texts = [];
    for ($n = 0; $n < 8; $n++) {
        verify($state['question']['index'] === $n, "Pregunta fuera de orden en $role/$n");
        verify($state['question']['stage'] === ($n < 4 ? 'general' : 'technical'), "Etapa incorrecta en $role/$n");
        $texts[] = $state['question']['text'];
        $state = Interview::answer('Realicé mediciones específicas, comprobé señales, documenté las causas y validé los resultados.', 'text', $client);
    }
    if ($role === 'reparacion') {
        foreach ($repairOriginal as $n => $needle) verify(str_contains($texts[$n], $needle), "Se modificó la pregunta original de reparación $n");
    } else {
        if ($shared === null) $shared = array_slice($texts, 0, 4);
        verify(array_slice($texts, 0, 4) === $shared, "No se compartieron las cuatro preguntas generales en $role");
        foreach ($expectedSpecialized[$role] as $n => $needle) {
            verify(str_contains($texts[$n + 4], $needle), "Pregunta específica incorrecta en $role/$n");
        }
        $specialized[$role] = array_slice($texts, 4);
    }
    verify($state['question']['stage'] === 'offer', "Falta sección opcional de inglés en $role");
    $state = Interview::answer('Sí', 'text', $client);
    verify(str_contains($state['question']['text'], $firstEnglish[$role]), "Inglés no adaptado en $role");
    for ($i = 0; $i < 3; $i++) {
        verify($state['question']['stage'] === 'english', "Sección de inglés incompleta en $role/$i");
        $state = Interview::answer('I tested the process and verified the result.', 'text', $client);
    }
    verify($state['status'] === 'finished', "No terminó la entrevista de $role");
    $report = Interview::evaluate($client);
    verify($report['role_title'] === $profile['title'], "El informe no conserva el puesto $role");
    verify(count($report['competency_labels']) === 4, "Competencias insuficientes en $role");
    verify(array_keys($report['competencies']) === array_keys($report['competency_labels']), "Las competencias y etiquetas no coinciden en $role");
    verify($report['result'] === 'acreditadas', "Evaluación sólida no acreditada en $role");
    verify($report['evidence']['specialized_sufficient'] === 4, "Cobertura específica incorrecta en $role");
    verify(($role === 'reparacion') === str_contains($report['summary'], 'preguntas técnicas'), "El resumen no distingue el área del puesto en $role");
    $pdf = PdfReport::generate(Interview::getState());
    verify(str_starts_with($pdf, '%PDF-1.4') && strlen($pdf) > 3000, "PDF no válido en $role");
    verify(($role === 'reparacion') === str_contains($pdf, iconv('UTF-8', 'Windows-1252', 'preguntas técnicas')), "El PDF no distingue las preguntas del puesto en $role");
    $dest = sys_get_temp_dir() . '/mech-robotix-' . $role . '.pdf';
    file_put_contents($dest, $pdf);
    echo "$role | " . implode(', ', array_keys($report['competencies'])) . " | $dest\n";
}
verify(count(array_unique(array_map(static fn($q) => implode('|', $q), $specialized))) === 5,
    'Las preguntas especializadas de los cinco puestos nuevos deben ser diferentes.');
foreach (['automatizacion', 'smt', 'calidad', 'pruebas', 'no-existe'] as $invalidRole) {
    try {
        Interview::start('Perfil inválido', $invalidRole);
        throw new RuntimeException("Se permitió el puesto eliminado o inexistente $invalidRole");
    } catch (ApiException $exception) {
        verify($exception->httpStatus === 422, "No se validó el puesto inválido $invalidRole");
    }
}
// Las secciones opcionales no deben afectar la evaluación de un puesto no técnico.
$state = Interview::start('Sin inglés en Gastronomía', 'gastronomia');
for ($n = 0; $n < 8; $n++) {
    $state = Interview::answer('No tengo detalles, pero lo resolví.', 'text', $client);
}
$state = Interview::answer('No', 'text', $client);
verify($state['status'] === 'finished', 'Gastronomía no terminó sin inglés.');
$report = Interview::evaluate($client);
verify($report['english']['status'] === 'no_evaluado', 'Se evaluó inglés opcional rechazado.');
verify($report['result'] === 'no_acreditadas', 'Las respuestas vagas no deben acreditar Gastronomía.');

Interview::start('Sesión anterior');
unset($_SESSION['interview']['role']);
verify(Interview::publicState()['role'] === 'reparacion', 'La sesión anterior sin puesto no recuperó reparación.');
Interview::start('Sesión nueva', 'programador');
$_SESSION['interview']['role'] = 'automatizacion';
verify(Interview::publicState()['status'] === 'idle', 'Una sesión obsoleta debe reiniciarse sin error.');
verify(Interview::getState() === [], 'La sesión obsoleta debe quedar vacía.');
echo "Seis perfiles, preguntas, evaluación, inglés, PDF y sesiones validados.\n";
