<?php
declare(strict_types=1);

/** Generador PDF independiente: fuentes estándar, texto WinAnsi y paginación automática. */
final class PdfReport
{
    private const W = 595.28;
    private const H = 841.89;
    private const LEFT = 47;
    private const RIGHT = 548;
    private const INK = '#182537';
    private const MUTED = '#657488';
    private const ACCENT = '#087A79';
    private const NAVY = '#10253A';

    private array $pages = [];
    private int $page = -1;
    private float $y = 0;
    private string $roleTitle = '';

    public static function generate(array $session): string
    {
        $pdf = new self();
        $pdf->roleTitle = (string) ($session['assessment']['role_title'] ?? $session['role_title'] ?? 'Técnico de Reparación');
        $pdf->newPage(true);
        $pdf->render($session);
        return $pdf->output();
    }

    private function cmd(string $command): void
    {
        $this->pages[$this->page] .= $command . "\n";
    }

    private function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');
        return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }

    private function box(float $x, float $top, float $w, float $h, string $color): void
    {
        $this->cmd($this->rgb($color) . ' rg');
        $this->cmd(sprintf('%.2F %.2F %.2F %.2F re f', $x, self::H - $top - $h, $w, $h));
    }

    private function line(float $x1, float $top1, float $x2, float $top2, string $color = '#E3E9ED', float $stroke = 0.8): void
    {
        $this->cmd($this->rgb($color) . ' RG ' . sprintf('%.2F w', $stroke));
        $this->cmd(sprintf('%.2F %.2F m %.2F %.2F l S', $x1, self::H - $top1, $x2, self::H - $top2));
    }

    private function pdfString(string $text): string
    {
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($encoded === false) $encoded = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
        return str_replace(["\\", '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $encoded);
    }

    private function write(float $x, float $baselineTop, string $text, float $size = 10.5, bool $bold = false, string $color = self::INK): void
    {
        $font = $bold ? 'F2' : 'F1';
        $this->cmd($this->rgb($color) . ' rg');
        $this->cmd(sprintf('BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',
            $font, $size, $x, self::H - $baselineTop, $this->pdfString($text)));
    }

    private function newPage(bool $cover = false): void
    {
        $this->pages[] = '';
        $this->page = count($this->pages) - 1;
        if ($cover) {
            $this->box(0, 0, self::W, 174, self::NAVY);
            $this->box(self::LEFT, 29, 26, 26, self::ACCENT);
            $this->write(self::LEFT + 8, 47.5, 'MR', 9, true, '#FFFFFF');
            $this->write(82, 46, 'MECH ROBOTIX / ENTREVISTAS', 11, true, '#FFFFFF');
            $this->write(self::LEFT, 87, 'INFORME DE ENTREVISTA', 9.5, true, '#7FD1C9');
            $this->write(self::LEFT, 119, 'Informe de competencias', 24, true, '#FFFFFF');
            $roleTitle = (string) ($this->roleTitle ?: 'Técnico de Reparación');
            $this->write(self::LEFT, 143, $roleTitle, 12, false, '#CBD8E5');
            $this->box(self::LEFT, 171, 130, 4, '#13A89E');
            $this->y = 202;
        } else {
            $this->write(self::LEFT, 39, 'MECH ROBOTIX / ENTREVISTAS', 10.3, true, self::NAVY);
            $this->write(432, 39, 'INFORME DE COMPETENCIAS', 9, true, self::MUTED);
            $this->line(self::LEFT, 50, self::RIGHT, 50);
            $this->y = 76;
        }
    }

    private function check(float $needed): void
    {
        if ($this->y + $needed > 755) $this->newPage();
    }

    private function approximateWidth(string $text, float $fontSize): float
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $units = 0;
        foreach ($chars as $c) {
            if ($c === ' ') $units += .27;
            elseif (preg_match('/[ilI1|!.,:;\'`]/u', $c)) $units += .25;
            elseif (preg_match('/[mwMWÁÉÍÓÚ]/u', $c)) $units += .82;
            elseif (preg_match('/[A-ZÑ0-9]/u', $c)) $units += .61;
            else $units += .52;
        }
        return $units * $fontSize;
    }

    private function wrap(string $text, float $maxWidth, float $fontSize): array
    {
        $all = [];
        foreach (preg_split('/\R/u', $text) ?: [''] as $segment) {
            $current = '';
            foreach (preg_split('/\s+/u', trim($segment), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $proposed = $current === '' ? $word : $current . ' ' . $word;
                if ($current !== '' && $this->approximateWidth($proposed, $fontSize) > $maxWidth) {
                    $all[] = $current;
                    $current = $word;
                } else {
                    $current = $proposed;
                }
            }
            if ($current !== '') $all[] = $current;
        }
        return $all ?: [''];
    }

    private function paragraph(string $text, float $x = self::LEFT, float $width = 501, float $size = 10.2, string $color = self::INK, float $leading = 15.5): void
    {
        foreach ($this->wrap($text, $width, $size) as $row) {
            $this->check($leading + 4);
            $this->write($x, $this->y + 10, $row, $size, false, $color);
            $this->y += $leading;
        }
    }

    private function title(string $text, float $minimumFollowing = 0): void
    {
        $this->check(49 + $minimumFollowing);
        $this->y += 15;
        $this->write(self::LEFT, $this->y + 13, $text, 14.5, true, self::NAVY);
        $this->y += 25;
        $this->line(self::LEFT, $this->y, self::RIGHT, $this->y, '#DCE5E9');
        $this->y += 13;
    }

    private function bulletList(array $items, bool $numbered = false): void
    {
        foreach ($items as $k => $item) {
            $lines = $this->wrap((string) $item, 469, 10.2);
            $this->check(count($lines) * 15 + 10);
            $this->write(self::LEFT + 2, $this->y + 11, $numbered ? ($k + 1) . '.' : '•', 11, true, self::ACCENT);
            foreach ($lines as $row) {
                $this->write(self::LEFT + 24, $this->y + 11, $row, 10.2);
                $this->y += 15;
            }
            $this->y += 8;
        }
    }

    private function render(array $session): void
    {
        $assessment = $session['assessment'];
        $date = new DateTimeImmutable($session['created_at']);
        $this->write(self::LEFT, $this->y + 10, 'PARTICIPANTE', 8.5, true, self::MUTED);
        $name = (string) $session['name'];
        $characters = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while (count($characters) > 2 && $this->approximateWidth(implode('', $characters) . '...', 11.5) > 260) {
            array_pop($characters);
        }
        $displayName = count($characters) < count(preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ? implode('', $characters) . '...' : $name;
        $this->write(118, $this->y + 10, $displayName, 11.5, true, self::NAVY);
        $this->write(405, $this->y + 10, $date->format('d/m/Y'), 10, false, self::MUTED);
        $this->y += 27;
        $status = $assessment['result'] ?? 'no_acreditadas';
        $color = $status === 'acreditadas' ? '#EAF6F4' : ($status === 'parciales' ? '#F1F5F8' : '#F6F4EF');
        $edge = $status === 'acreditadas' ? '#13A89E' : ($status === 'parciales' ? '#63869B' : '#A38B5E');
        $this->box(self::LEFT, $this->y, 501, 46, $color);
        $this->box(self::LEFT, $this->y, 4, 46, $edge);
        $this->write(self::LEFT + 17, $this->y + 18, 'RESULTADO DE COMPETENCIAS', 8.2, true, $edge);
        $headline = $this->wrap($assessment['headline'], 460, 12);
        $this->write(self::LEFT + 17, $this->y + 36, $headline[0], 12, true, self::NAVY);
        $this->y += 63;

        $this->write(self::LEFT, $this->y + 10, 'EVIDENCIA SUFICIENTE', 8.5, true, self::MUTED);
        $this->y += 21;
        $specialized = $assessment['evidence']['specialized_sufficient'] ?? $assessment['evidence']['technical_sufficient'];
        $label = ($session['role'] ?? 'reparacion') === 'reparacion' ? 'preguntas técnicas' : 'preguntas específicas del puesto';
        $this->paragraph(sprintf('%d de %d respuestas; %d de 4 %s.',
            $assessment['evidence']['sufficient'], $assessment['evidence']['total'], $specialized, $label),
            self::LEFT, 501, 11, self::NAVY);
        $this->title('Resumen de la entrevista');
        $this->paragraph($assessment['summary']);
        $this->y += 9;
        $this->title('Recomendación para reclutamiento');
        $this->paragraph($assessment['recommendation']);
        $this->title('Competencias evaluadas');
        $labels = $assessment['competency_labels'] ?? ['hardware' => 'Hardware y electrónica', 'diagnostico' => 'Diagnóstico', 'servidores' => 'Servidores y almacenamiento', 'comunicacion' => 'Comunicación'];
        foreach ($labels as $key => $label) {
            if (!isset($assessment['competencies'][$key])) continue;
            $item = $assessment['competencies'][$key];
            $this->check(48);
            $this->write(self::LEFT, $this->y + 11, $label, 10.5, true, self::NAVY);
            $this->write(496, $this->y + 11, $item['score'] . ' / 5', 10.5, true, self::ACCENT);
            $this->box(self::LEFT, $this->y + 18, 501, 5.5, '#E5ECF0');
            $this->box(self::LEFT, $this->y + 18, 501 * $item['score'] / 5, 5.5, '#0E938C');
            $this->y += 31;
            $this->paragraph((string) $item['note'], self::LEFT, 501, 9.2, self::MUTED, 13.5);
            if (!empty($item['source_questions'])) {
                $this->paragraph('Respaldo: preguntas ' . implode(', ', $item['source_questions']), self::LEFT, 501, 8.6, self::ACCENT, 12.5);
            }
            $this->y += 7;
        }
        $this->title('Brechas de competencias', 65);
        $this->bulletList($assessment['critical_gaps'] ?: ['No se identificaron brechas críticas en las competencias calificadas.']);
        $this->title('Fortalezas identificadas', 65);
        $this->bulletList($assessment['strengths'] ?: ['No se identificaron fortalezas con evidencia suficiente.']);
        $this->title('Aspectos por reforzar', 65);
        $this->bulletList($assessment['improvements']);
        $this->title('Próximos pasos', 65);
        $this->bulletList($assessment['next_steps'], true);
        $this->title('Evidencia por pregunta', 70);
        foreach ($assessment['answer_reviews'] as $review) {
            $this->check(49);
            $this->write(self::LEFT, $this->y + 11, 'Pregunta ' . $review['number'] . ' - ' . $review['score'] . ' / 4', 10.2, true, self::NAVY);
            $this->y += 20;
            $this->paragraph($review['note'], self::LEFT, 501, 9.5, self::MUTED, 14);
            $this->y += 8;
        }
        $this->title('Comunicación en inglés');
        $this->write(self::LEFT, $this->y + 10, 'Resultado orientativo: ' . $assessment['english']['level'], 11, true, self::NAVY);
        $this->y += 20;
        $this->paragraph($assessment['english']['comment']);
        $this->y += 17;
        $this->check(56);
        $this->box(self::LEFT, $this->y, 501, 1, '#DAE5EA');
        $this->y += 15;
        $this->paragraph('Este informe refleja únicamente las respuestas registradas. Las puntuaciones indican evidencia observada; no sustituyen una validación de competencias ni la decisión humana de contratación. STAR complementa la evaluación. El inglés transcrito no permite evaluar pronunciación.', self::LEFT, 501, 8.9, self::MUTED, 13);

        foreach ($this->pages as $index => $_) {
            $this->page = $index;
            $this->line(self::LEFT, 777, self::RIGHT, 777, '#DCE5E9');
            $this->write(self::LEFT, 794, 'MECH ROBOTIX · INFORME DE COMPETENCIAS', 8, false, self::MUTED);
            $this->write(504, 794, sprintf('%02d / %02d', $index + 1, count($this->pages)), 8.8, true, self::MUTED);
        }
    }

    private function output(): string
    {
        $count = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $count; $i++) $kids[] = (5 + $i * 2) . ' 0 R';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $index => $stream) {
            $id = 5 + $index * 2;
            $streamId = $id + 1;
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $streamId . ' 0 R >>';
            $objects[$streamId] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }
        ksort($objects);
        $result = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($result);
            $result .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefAt = strlen($result);
        $result .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach (array_keys($objects) as $id) {
            $result .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
        }
        $result .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefAt . "\n%%EOF";
        return $result;
    }
}
