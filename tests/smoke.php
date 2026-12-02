<?php
declare(strict_types=1);

// Ejecutar: php tests/smoke.php
require dirname(__DIR__) . '/src/PdfReport.php';
require dirname(__DIR__) . '/src/Interview.php';

$sample = [
    'name' => 'María López',
    'created_at' => '2026-11-13T12:00:00-07:00',
    'assessment' => [
        'result' => 'no_acreditadas',
        'headline' => 'Competencias mínimas no acreditadas',
        'summary' => 'Solo 1 de 8 respuestas aportó evidencia suficiente. Durante la conversación, la persona describió una estrategia ordenada para diagnosticar fallas de encendido y documentar reparaciones. Conviene profundizar en controladoras RAID, repuestos de servidor y criterios para validar una intervención.',
        'evidence' => ['sufficient' => 1, 'total' => 8, 'technical_sufficient' => 0],
        'recommendation' => 'No recomendar avanzar con la evidencia disponible; solicitar revisión humana o comprobación técnica adicional si procede.',
        'critical_gaps' => ['Servidores y almacenamiento: no hay evidencia suficiente de conocimientos específicos.', 'Comunicación técnica: faltaron ejemplos concretos.'],
        'answer_reviews' => array_map(static fn($n) => [
            'number' => $n,
            'score' => $n === 1 ? 4 : 1,
            'note' => $n === 1 ? 'Describió revisión eléctrica y diagnóstico de una falla concreta.' : 'No especificó medidas, procedimientos o resultados para acreditar la competencia.',
        ], range(1, 8)),
        'competencies' => [
            'hardware' => ['score' => 4, 'note' => 'Identificó componentes principales y explicó medidas de prueba iniciales.'],
            'diagnostico' => ['score' => 3, 'note' => 'Presentó un orden de revisión adecuado, aunque faltó confirmar pruebas cruzadas.'],
            'servidores' => ['score' => 2, 'note' => 'Mencionó RAID, sin ampliar procedimientos de recuperación ni validación.'],
            'comunicacion' => ['score' => 2, 'note' => 'No hubo evidencia suficiente de comunicación con clientes o equipo.'],
        ],
        'strengths' => [
            'Buena organización al describir los pasos de diagnóstico.',
            'Reconoce la importancia de proteger los componentes ante descargas electrostáticas.',
            'Comunica problemas técnicos en términos accesibles.',
        ],
        'improvements' => [
            'Repasar las diferencias entre RAID 0, RAID 1, RAID 5 y RAID 10.',
            'Practicar diagnóstico sistemático de RAM, fuente de poder y tarjeta madre.',
            'Documentar con mayor precisión las pruebas realizadas y sus resultados.',
        ],
        'next_steps' => [
            'Resolver tres escenarios de diagnóstico sin consultar apuntes.',
            'Revisar administración de almacenamiento y alertas SMART en servidores.',
            'Preparar ejemplos de reparaciones reales con resultados verificables.',
        ],
        'english' => ['status' => 'no_evaluado', 'level' => 'No evaluado', 'comment' => 'La persona decidió no realizar esta sección. No se infiere su nivel de inglés.'],
    ],
];
$pdf = PdfReport::generate($sample);
assert(str_starts_with($pdf, '%PDF-1.4'));
assert(str_contains($pdf, '%%EOF'));
$path = sys_get_temp_dir() . '/mech-robotix-smoke-report.pdf';
file_put_contents($path, $pdf);
if (strlen($pdf) < 3500) throw new RuntimeException('El PDF parece incompleto.');

echo "PDF validado: $path (" . strlen($pdf) . " bytes)\n";
