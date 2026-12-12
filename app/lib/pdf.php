<?php
declare(strict_types=1);
/* Gerador de PDF mínimo (sem bibliotecas externas): texto Helvetica, retângulos, linhas e uma imagem JPEG. */

final class Pdf
{
    public const L = 841.89, A = 595.28; // A4 paisagem
    private array $paginas = [];
    private string $atual = '';
    private ?array $img = null;

    // larguras Helvetica / Helvetica-Bold (ASCII 32..126), em milésimos de em
    private const W = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const WB = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    public function novaPagina(): void
    {
        if ($this->atual !== '') $this->paginas[] = $this->atual;
        $this->atual = "0.5 w\n";
    }

    public function fim(): string
    {
        if ($this->atual !== '') { $this->paginas[] = $this->atual; $this->atual = ''; }
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $n = 5;
        $xobj = '';
        if ($this->img) {
            [$w, $h, $dados] = $this->img;
            $obj[$n] = ["<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($dados) . ' >>', $dados];
            $xobj = "/XObject << /Im1 $n 0 R >>";
            $n++;
        }
        $kids = [];
        foreach ($this->paginas as $c) {
            $z = gzcompress($c, 6);
            $obj[$n] = ['<< /Filter /FlateDecode /Length ' . strlen($z) . ' >>', $z];
            $obj[$n + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> %s >> /Contents %d 0 R >>', self::L, self::A, $xobj, $n);
            $kids[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($obj);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offs = [];
        foreach ($obj as $i => $o) {
            $offs[$i] = strlen($out);
            $out .= "$i 0 obj\n" . (is_array($o) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o) . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref' . "\n0 " . ($n) . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $n; $i++) $out .= sprintf("%010d 00000 n \n", $offs[$i] ?? 0);
        $out .= "trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $out;
    }

    /** Carrega o logo (qualquer formato que o GD leia) como JPEG sobre fundo branco. */
    public function logo(string $arquivo): ?array
    {
        if (!function_exists('imagecreatefromstring') || !is_file($arquivo)) return null;
        $im = @imagecreatefromstring((string)file_get_contents($arquivo));
        if (!$im) return null;
        $w = imagesx($im); $h = imagesy($im);
        $fundo = imagecreatetruecolor($w, $h);
        imagefill($fundo, 0, 0, imagecolorallocate($fundo, 255, 255, 255));
        imagecopy($fundo, $im, 0, 0, 0, 0, $w, $h);
        ob_start(); imagejpeg($fundo, null, 90); $jpg = (string)ob_get_clean();
        $this->img = [$w, $h, $jpg];
        return [$w, $h];
    }

    public function imagem(float $x, float $y, float $w, float $h): void
    {
        if (!$this->img) return;
        $this->atual .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q\n", $w, $h, $x, self::A - $y - $h);
    }

    private static function cor(string $hex): string
    {
        $n = hexdec(ltrim($hex, '#'));
        return sprintf('%.3f %.3f %.3f', ($n >> 16) / 255, (($n >> 8) & 255) / 255, ($n & 255) / 255);
    }

    public function ret(float $x, float $y, float $w, float $h, ?string $preench, ?string $borda = null, float $esp = 0.5): void
    {
        $s = '';
        if ($preench) $s .= self::cor($preench) . ' rg ';
        if ($borda) $s .= self::cor($borda) . " RG $esp w ";
        $op = $preench && $borda ? 'B' : ($preench ? 'f' : 'S');
        $this->atual .= $s . sprintf("%.2f %.2f %.2f %.2f re %s\n", $x, self::A - $y - $h, $w, $h, $op);
    }

    public function linha(float $x1, float $y1, float $x2, float $y2, string $cor, float $esp = 0.5): void
    {
        $this->atual .= self::cor($cor) . sprintf(" RG %.2f w %.2f %.2f m %.2f %.2f l S\n", $esp, $x1, self::A - $y1, $x2, self::A - $y2);
    }

    public static function largura(string $t, float $tam, bool $negrito = false): float
    {
        $tab = $negrito ? self::WB : self::W;
        $t = strtr($t, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c',
            'Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C','·'=>'.','—'=>'-','–'=>'-']);
        $w = 0;
        foreach (str_split($t) as $c) { $o = ord($c); $w += ($o >= 32 && $o <= 126) ? $tab[$o - 32] : 556; }
        return $w * $tam / 1000;
    }

    /** Corta o texto com "…" para caber em $max pontos. */
    public static function caber(string $t, float $tam, bool $neg, float $max): string
    {
        if (self::largura($t, $tam, $neg) <= $max) return $t;
        while (mb_strlen($t) > 1 && self::largura($t . '...', $tam, $neg) > $max) $t = mb_substr($t, 0, -1);
        return rtrim($t) . '...';
    }

    /** $y = linha de base medida a partir do topo. $alinha: e (esquerda) | c (centro) | d (direita). */
    public function texto(float $x, float $y, string $t, float $tam = 9, bool $neg = false, string $cor = '#1A1A1A', string $alinha = 'e'): void
    {
        $w = self::largura($t, $tam, $neg);
        if ($alinha === 'c') $x -= $w / 2;
        if ($alinha === 'd') $x -= $w;
        $enc = iconv('UTF-8', 'Windows-1252//TRANSLIT', strtr($t, ['—' => '-', '–' => '-']));
        if ($enc === false) $enc = '';
        $enc = strtr($enc, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->atual .= sprintf("BT /%s %.2f Tf %s rg %.2f %.2f Td (%s) Tj ET\n", $neg ? 'F2' : 'F1', $tam, self::cor($cor), $x, self::A - $y, $enc);
    }
}

const MESES_PT = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const SEM_LETRA = ['SEG', 'TER', 'QUA', 'QUI', 'SEX', 'SÁB', 'DOM'];

function hm_pdf(float $h): string { $m = (int)round($h * 60); return intdiv($m, 60) . 'h' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT); }

/** PDF da escala de $de a $ate (meses 'Y-m'), uma página por mês. $so = id de um colaborador (opcional). */
function pdf_escala(array $dados, string $de, string $ate, ?string $so = null): string
{
    $cal = new Calendario($dados);
    $marca = $dados['config']['marca'] ?? [];
    $corM = preg_match('/^#[0-9A-Fa-f]{6}$/', $marca['cor'] ?? '') ? $marca['cor'] : '#F08E00';
    $pdf = new Pdf();
    $logoArq = APP_DIR . '/logo.png';
    if (!empty($marca['logo']) && preg_match('/^logo-[0-9a-f]{8}\.(png|jpg|webp)$/', $marca['logo']) && is_file(DADOS_DIR . '/' . $marca['logo'])) $logoArq = DADOS_DIR . '/' . $marca['logo'];
    $logo = $pdf->logo($logoArq);
    $COR = ['t' => ['#FFFFFF', '#1A1A1A', 'T'], 'f' => [$corM, '#FFFFFF', 'F'], 'd' => ['#E2E2E2', '#404040', 'D'],
            'h' => ['#1A1A1A', '#FFFFFF', 'FER'], 'v' => ['#DCE6F0', '#1F3B5A', 'FÉR'], 'n' => ['#F4F4F4', '#B0B0B0', '–']];
    $M = 28.0;
    $LARG = Pdf::L - 2 * $M;
    $paginas = [];
    for ($x = dn("$de-01"); $x <= dn("$ate-01"); $x = fim_do_mes($x) + 1) $paginas[] = $x;
    $total = count($paginas);

    foreach ($paginas as $pg => $ini) {
        $fim = fim_do_mes($ini);
        $nd = $fim - $ini + 1;
        $funcs = array_values(array_filter($dados['funcionarios'], function ($f) use ($cal, $ini, $fim, $so) {
            if ($so !== null && $f['id'] !== $so) return false;
            for ($y = $ini; $y <= $fim; $y++) if ($cal->empregado($f['id'], $y)) return true;
            return false;
        }));
        $pdf->novaPagina();
        // cabeçalho
        if ($logo) { $lh = 40; $lw = min(120, $lh * $logo[0] / $logo[1]); $pdf->imagem($M, $M - 4, $lw, $lw * $logo[1] / $logo[0]); }
        $pdf->texto(Pdf::L - $M, $M + 8, $marca['empresa'] ?? 'Minha Empresa', 13, true, '#1A1A1A', 'd');
        $pdf->texto(Pdf::L - $M, $M + 20, $marca['subtitulo'] ?? '', 8, false, '#6B6B6B', 'd');
        $pdf->texto(Pdf::L - $M, $M + 30, 'Escala de Trabalho', 8, false, '#6B6B6B', 'd');
        $pdf->ret($M, $M + 40, $LARG, 2.5, $corM);
        $mesN = (int)gmdate('n', $ini * 86400);
        $pdf->texto($M, $M + 62, 'ESCALA DE TRABALHO — ' . mb_strtoupper(MESES_PT[$mesN - 1], 'UTF-8') . ' ' . gmdate('Y', $ini * 86400), 14, true);
        $R = $cal->regra($fim);
        $h = $R['horario'];
        $sub = $R['nome'] . ($h['entrada'] ? " · {$h['entrada']} às {$h['almoco']} e {$h['retorno']} às {$h['saida']}" . ($R['horas_dia'] ? ' (' . hm_pdf($R['horas_dia']) . '/dia)' : '') : '')
            . ($R['domingo_aberto'] ? ' · domingo entra no rodízio' : ' · domingo: descanso');
        foreach ($cal->regras as $rr) if ($rr['desde'] > $ini && $rr['desde'] <= $fim) $sub .= ' · até ' . br($rr['desde'] - 1) . ': regra anterior';
        $pdf->texto($M, $M + 76, $sub, 8.5, false, '#6B6B6B');

        // tabela
        $wNome = 150.0; $wTot = 38.0;
        $wDia = ($LARG - $wNome - 3 * $wTot) / $nd;
        $y0 = $M + 86;
        $hCab = 24.0;
        $disp = Pdf::A - $y0 - $hCab - 150;
        $hLin = max(12.0, min(22.0, $disp / max(1, count($funcs) + 1)));
        $pdf->ret($M, $y0, $wNome, $hCab, $corM);
        $pdf->texto($M + 6, $y0 + 15, 'COLABORADOR', 8, true, '#FFFFFF');
        for ($i = 0; $i < $nd; $i++) {
            $dia = $ini + $i;
            $xx = $M + $wNome + $i * $wDia;
            $dom = dsem($dia) === 6; $fer = isset($cal->fer[iso($dia)]);
            $pdf->ret($xx, $y0, $wDia, $hCab, $fer ? '#1A1A1A' : ($dom ? '#B36A00' : $corM), '#FFFFFF', 0.4);
            $pdf->texto($xx + $wDia / 2, $y0 + 10, (string)($i + 1), 7.5, true, '#FFFFFF', 'c');
            $pdf->texto($xx + $wDia / 2, $y0 + 19, SEM_LETRA[dsem($dia)], 5, false, '#FFFFFF', 'c');
        }
        foreach (['DIAS', 'FOLGAS', 'HORAS'] as $k => $t) {
            $xx = $M + $wNome + $nd * $wDia + $k * $wTot;
            $pdf->ret($xx, $y0, $wTot, $hCab, '#1A1A1A', '#FFFFFF', 0.4);
            $pdf->texto($xx + $wTot / 2, $y0 + 15, $t, 6.5, true, '#FFFFFF', 'c');
        }
        $y = $y0 + $hCab;
        $tamCod = min(7.0, $hLin * 0.42, $wDia * 0.36);
        foreach ($funcs as $j => $f) {
            $pdf->ret($M, $y, $wNome, $hLin, $j % 2 ? '#FAF8F5' : '#FFFFFF', '#E8E1D6', 0.4);
            $pdf->texto($M + 6, $y + $hLin / 2 + 1, Pdf::caber($f['nome'], 7.5, true, $wNome - 10), 7.5, true);
            if ($hLin >= 18) $pdf->texto($M + 6, $y + $hLin / 2 + 8, $f['sexo'] . (!empty($f['admissao']) && $f['admissao'] >= iso($ini) ? ' · admissão ' . br(dn($f['admissao'])) : '') . (!empty($f['desligamento']) && $f['desligamento'] <= iso($fim) ? ' · desligamento ' . br(dn($f['desligamento'])) : ''), 5.5, false, '#6B6B6B');
            $trab = 0; $folg = 0; $horas = 0.0;
            for ($i = 0; $i < $nd; $i++) {
                $dia = $ini + $i;
                $c = $cal->codigo($f['id'], $dia);
                if ($c === 't') { $trab++; $horas += (float)($cal->regra($dia)['horas_dia'] ?? 0); }
                if ($c === 'f') $folg++;
                [$fundo, $tinta, $rot] = $COR[$c];
                $xx = $M + $wNome + $i * $wDia;
                $pdf->ret($xx, $y, $wDia, $hLin, $fundo, '#E8E1D6', 0.4);
                $pdf->texto($xx + $wDia / 2, $y + $hLin / 2 + $tamCod * 0.35, $rot, $rot === 'T' ? $tamCod : $tamCod * 0.85, true, $tinta, 'c');
            }
            foreach ([(string)$trab, (string)$folg, $horas ? hm_pdf($horas) : '—'] as $k => $t) {
                $xx = $M + $wNome + $nd * $wDia + $k * $wTot;
                $pdf->ret($xx, $y, $wTot, $hLin, $j % 2 ? '#FAF8F5' : '#FFFFFF', '#E8E1D6', 0.4);
                $pdf->texto($xx + $wTot / 2, $y + $hLin / 2 + 2.5, $t, 7, true, '#1A1A1A', 'c');
            }
            $y += $hLin;
        }
        if ($so === null) {
            $pdf->ret($M, $y, $wNome, $hLin, '#FDF3E1', '#E8E1D6', 0.4);
            $pdf->texto($M + 6, $y + $hLin / 2 + 2.5, 'EM SERVIÇO NO DIA', 7, true, '#B36A00');
            for ($i = 0; $i < $nd; $i++) {
                $dia = $ini + $i;
                $aberto = !isset($cal->fer[iso($dia)]);
                $n = 0; $alguem = false;
                foreach ($cal->func as $id => $_) { $c = $cal->codigo($id, $dia); if ($c === 't') $n++; if ($c === 't' || $c === 'f') $alguem = true; }
                $xx = $M + $wNome + $i * $wDia;
                $baixo = $aberto && $alguem && $n < max(1, $cal->regra($dia)['min_em_servico']);
                $pdf->ret($xx, $y, $wDia, $hLin, $baixo ? '#FDECEE' : '#FDF3E1', '#E8E1D6', 0.4);
                $pdf->texto($xx + $wDia / 2, $y + $hLin / 2 + 2.5, ($aberto && $alguem) ? (string)$n : '–', 7, true, $baixo ? '#B00020' : '#1A1A1A', 'c');
            }
            $y += $hLin;
        }

        // legenda
        $y += 16;
        $xx = $M;
        foreach ([['t', 'Trabalho'], ['f', 'Folga'], ['d', 'Domingo (descanso)'], ['h', 'Feriado (empresa fechada)'], ['v', 'Férias'], ['n', 'Fora do quadro']] as [$c, $t]) {
            [$fundo, $tinta, $rot] = $COR[$c];
            $pdf->ret($xx, $y - 8, 18, 11, $fundo, '#CFC6B8', 0.4);
            $pdf->texto($xx + 9, $y, $rot, 5.5, true, $tinta, 'c');
            $pdf->texto($xx + 22, $y, $t, 7.5, false, '#404040');
            $xx += 30 + Pdf::largura($t, 7.5) + 10;
        }
        $y += 14;
        $fer = feriados($dados, $ini, $fim);
        if ($fer) {
            $t = 'Feriados: ' . implode(' · ', array_map(fn($k, $v) => substr($k, 8, 2) . '/' . substr($k, 5, 2) . ' (' . mb_strtolower(SEM_LETRA[dsem(dn($k))], 'UTF-8') . ') ' . $v, array_keys($fer), $fer));
            $pdf->texto($M, $y, Pdf::caber($t, 7.5, false, $LARG), 7.5, false, '#404040');
            $y += 11;
        }
        foreach ($dados['ferias'] as $v) {
            if ($v['fim'] < iso($ini) || $v['inicio'] > iso($fim) || !isset($cal->func[$v['func']]) || ($so !== null && $v['func'] !== $so)) continue;
            $pdf->texto($M, $y, 'Férias: ' . $cal->func[$v['func']]['nome'] . ' — ' . br(dn($v['inicio'])) . ' a ' . br(dn($v['fim'])) . ' (' . (dn($v['fim']) - dn($v['inicio']) + 1) . ' dias), retorno ' . br(dn($v['fim']) + 1), 7.5, false, '#404040');
            $y += 11;
        }

        // assinaturas e rodapé
        $ya = Pdf::A - $M - 30;
        $pdf->linha($M + 60, $ya, $M + 300, $ya, '#1A1A1A', 0.6);
        $pdf->texto($M + 180, $ya + 10, ($marca['empresa'] ?? 'Empresa') . ' — Responsável', 7.5, false, '#404040', 'c');
        $pdf->linha(Pdf::L - $M - 300, $ya, Pdf::L - $M - 60, $ya, '#1A1A1A', 0.6);
        $pdf->texto(Pdf::L - $M - 180, $ya + 10, 'Ciente do(s) colaborador(es)', 7.5, false, '#404040', 'c');
        $pdf->texto($M, Pdf::A - $M + 8, 'Gerado em ' . date('d/m/Y H:i') . ' · ' . ($marca['empresa'] ?? '') . ' · ' . ($marca['subtitulo'] ?? ''), 6.5, false, '#9A9A9A');
        $pdf->texto(Pdf::L - $M, Pdf::A - $M + 8, 'Página ' . ($pg + 1) . ' de ' . $total, 6.5, false, '#9A9A9A', 'd');
    }
    return $pdf->fim();
}
