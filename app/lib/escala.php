<?php
declare(strict_types=1);
/*
 * Núcleo do portal de escalas.
 *
 * Códigos por dia:  n fora do quadro · v férias · h feriado (empresa fechada)
 *                   d domingo de descanso (domingo fechado) · f folga · t trabalho
 * Datas internas = nº do dia desde 1970-01-01 (int). Segunda = 0 ... domingo = 6.
 *
 * As regras valem a partir de uma data ("regras" = lista ordenada por "desde").
 * Folgas: dados.folgas[id][data] = 'a' (gerada) | 'm' (marcada pelo admin — o gerador respeita).
 * Bloqueios: dados.bloqueios[id] = [datas] onde o admin tirou a folga — o gerador não põe folga ali.
 */

function dn(string $s): int
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new InvalidArgumentException("data inválida: $s");
    }
    return intdiv(gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]), 86400);
}
function iso(int $x): string { return gmdate('Y-m-d', $x * 86400); }
function br(int $x): string { return gmdate('d/m/Y', $x * 86400); }
function dsem(int $x): int { return ($x + 3) % 7; }
function segunda(int $x): int { return $x - dsem($x); }
function ano(int $x): int { return (int)gmdate('Y', $x * 86400); }
function mes_de(int $x): string { return gmdate('Y-m', $x * 86400); }
function fim_do_mes(int $x): int { return dn(gmdate('Y-m-t', $x * 86400)); }
function hoje(): int { return dn(date('Y-m-d')); }
function soma_meses(int $x, int $n): int
{
    [$a, $m] = array_map('intval', explode('-', gmdate('Y-m', $x * 86400)));
    $m += $n - 1;
    return dn(sprintf('%04d-%02d-01', $a + intdiv($m, 12), $m % 12 + 1));
}

const SEM_CURTO = ['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];

function cpf_valido(string $c): bool
{
    if (!preg_match('/^\d{11}$/', $c) || preg_match('/^(\d)\1{10}$/', $c)) return false;
    foreach ([9, 10] as $t) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) $s += (int)$c[$i] * ($t + 1 - $i);
        if ((($s * 10) % 11) % 10 !== (int)$c[$t]) return false;
    }
    return true;
}

function pascoa(int $ano): int
{
    $a = $ano % 19; $b = intdiv($ano, 100); $c = $ano % 100;
    $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31); $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return dn(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
}

/** @return array<string,string> iso => nome */
function feriados(array $dados, int $ini, int $fim): array
{
    $cfg = $dados['feriados'];
    $out = [];
    for ($a = ano($ini); $a <= ano($fim); $a++) {
        foreach ($cfg['fixos'] as $mmdd => $nome) {
            [$m, $d] = array_map('intval', explode('-', $mmdd));
            if (checkdate($m, $d, $a)) $out[sprintf('%04d-%02d-%02d', $a, $m, $d)] = $nome;
        }
        if ($cfg['sexta_santa'] ?? true) $out[iso(pascoa($a) - 2)] = 'Sexta-feira Santa';
    }
    foreach ($cfg['extras'] ?? [] as $k => $v) $out[$k] = $v;
    foreach ($cfg['removidos'] ?? [] as $r) unset($out[$r]);
    ksort($out);
    $a = iso($ini); $b = iso($fim);
    return array_filter($out, fn($k) => $k >= $a && $k <= $b, ARRAY_FILTER_USE_KEY);
}

const REGRA_PADRAO = [
    'nome' => 'Escala 5x2 · 42h',
    'folgas_semana' => 2,             // dias de descanso por semana (domingo fechado conta como 1)
    'domingo_aberto' => false,        // true = domingo entra no rodízio de folgas
    'folga_em_feriado' => true,       // false = gerador nunca põe folga em feriado
    'max_descanso_seguido' => 2,      // 1 = folgas nunca juntas; 2 = até 2 dias seguidos...
    'max_folgas_mesmo_dia' => 1,      // quantos colaboradores podem folgar no mesmo dia
    'min_em_servico' => 1,            // mínimo de pessoas trabalhando por dia aberto
    'domingos_min' => ['Feminino' => 2, 'Masculino' => 1, 'Outro' => 1],
    'domingos_max' => ['Feminino' => 3, 'Masculino' => 2, 'Outro' => 2],
    'horas_dia' => 8.4,
    'horario' => ['entrada' => '08:00', 'almoco' => '12:00', 'retorno' => '14:00', 'saida' => '18:24'],
];

function normalizar_regra(array $r): array
{
    $o = array_replace(REGRA_PADRAO, $r);
    $o['domingos_min'] = array_replace(REGRA_PADRAO['domingos_min'], $r['domingos_min'] ?? []);
    $o['domingos_max'] = array_replace(REGRA_PADRAO['domingos_max'], $r['domingos_max'] ?? []);
    $o['horario'] = array_replace(REGRA_PADRAO['horario'], $r['horario'] ?? []);
    return $o;
}

final class Calendario
{
    public array $dados;
    public int $inicio, $geradoAte;
    public array $fer = [], $func = [], $ferias = [], $folgas = [], $bloq = [], $regras = [];
    private array $cacheRegra = [];

    public function __construct(array $dados)
    {
        $this->dados = $dados;
        $c = $dados['config'];
        $this->inicio = dn($c['inicio']);
        $this->geradoAte = dn($c['gerado_ate']);
        $this->fer = feriados($dados, $this->inicio, dn((ano($this->geradoAte) + 2) . '-12-31'));
        foreach ($dados['funcionarios'] as $f) $this->func[$f['id']] = $f;
        foreach ($dados['ferias'] as $v) $this->ferias[$v['func']][] = [dn($v['inicio']), dn($v['fim'])];
        foreach ($this->func as $id => $_) {
            $this->folgas[$id] = $dados['folgas'][$id] ?? [];
            $this->bloq[$id] = array_fill_keys($dados['bloqueios'][$id] ?? [], true);
        }
        foreach ($dados['regras'] as $i => $r) $this->regras[] = ['desde' => dn($r['desde']), 'i' => $i] + normalizar_regra($r);
        usort($this->regras, fn($a, $b) => $a['desde'] <=> $b['desde']);
    }

    public function regra(int $x): array
    {
        if (isset($this->cacheRegra[$x])) return $this->cacheRegra[$x];
        $r = $this->regras[0];
        foreach ($this->regras as $rr) if ($rr['desde'] <= $x) $r = $rr;
        return $this->cacheRegra[$x] = $r;
    }

    public function empregado(string $id, int $x): bool
    {
        $f = $this->func[$id];
        if (!empty($f['admissao']) && $x < dn($f['admissao'])) return false;
        if (!empty($f['desligamento']) && $x > dn($f['desligamento'])) return false;
        return true;
    }

    public function emFerias(string $id, int $x): bool
    {
        foreach ($this->ferias[$id] ?? [] as [$a, $b]) if ($a <= $x && $x <= $b) return true;
        return false;
    }

    public function base(string $id, int $x): string
    {
        if (!$this->empregado($id, $x)) return 'n';
        if ($this->emFerias($id, $x)) return 'v';
        if (isset($this->fer[iso($x)])) return 'h';
        if (dsem($x) === 6 && !$this->regra($x)['domingo_aberto']) return 'd';
        return 't';
    }

    public function temFolga(string $id, int $x): bool { return isset($this->folgas[$id][iso($x)]); }

    public function codigo(string $id, int $x): string
    {
        $b = $this->base($id, $x);
        // folga prevalece sobre feriado e domingo de descanso
        return (($b === 't' || $b === 'h' || $b === 'd') && $this->temFolga($id, $x)) ? 'f' : $b;
    }

    public function faixa(string $id, ?int $ini = null, ?int $fim = null): string
    {
        $ini ??= $this->inicio; $fim ??= $this->geradoAte;
        $s = '';
        for ($x = $ini; $x <= $fim; $x++) $s .= $this->codigo($id, $x);
        return $s;
    }

    /** Descanso para a regra de dias seguidos (feriado não conta). $extra = [iso => true] simulado. */
    public function descansa(string $id, int $x, array $extra = []): bool
    {
        $b = $this->base($id, $x);
        if ($b === 'd' || $b === 'v') return true;
        if ($b === 't') return $this->temFolga($id, $x) || isset($extra[iso($x)]);
        return false;
    }

    public function sequenciaDescanso(string $id, int $x, array $extra = []): int
    {
        if (!$this->descansa($id, $x, $extra)) return 0;
        $n = 1;
        for ($y = $x - 1; $this->descansa($id, $y, $extra); $y--) $n++;
        for ($y = $x + 1; $this->descansa($id, $y, $extra); $y++) $n++;
        return $n;
    }

    public function emServico(int $x, ?string $semId = null): int
    {
        $n = 0;
        foreach ($this->func as $id => $_) if ($id !== $semId && $this->codigo($id, $x) === 't') $n++;
        return $n;
    }

    public function folgasNoDia(int $x): array
    {
        $o = [];
        foreach ($this->func as $id => $_) if ($this->codigo($id, $x) === 'f') $o[] = $id;
        return $o;
    }

    /** Domingos de descanso do mês (folga em domingo aberto, ou feriado em domingo). */
    public function domingosDescanso(string $id, string $mes): int
    {
        $n = 0;
        foreach ($this->domingosDoMes($mes) as $x) {
            $c = $this->codigo($id, $x);
            if ($c === 'f' || $c === 'h') $n++;
        }
        return $n;
    }

    public function domingosDoMes(string $mes): array
    {
        $o = [];
        for ($x = dn("$mes-01"); $x <= fim_do_mes(dn("$mes-01")); $x++) if (dsem($x) === 6) $o[] = $x;
        return $o;
    }

    /** Domingos abertos em que o colaborador pode trabalhar/folgar no mês (≥ $de). */
    public function domingosDisponiveis(string $id, string $mes, int $de = PHP_INT_MIN): array
    {
        return array_values(array_filter($this->domingosDoMes($mes),
            fn($x) => $x >= $de && $this->base($id, $x) === 't'));
    }

    public function nome(string $id): string
    {
        return mb_convert_case(explode(' ', $this->func[$id]['nome'])[0], MB_CASE_TITLE, 'UTF-8');
    }

    public function sexo(string $id): string
    {
        $s = $this->func[$id]['sexo'] ?? 'Outro';
        return in_array($s, ['Feminino', 'Masculino'], true) ? $s : 'Outro';
    }
}

// =================================================================== gerador

/** Distância de rodízio: k dias para frente = 2k; para trás = 2k+1. */
function dist_rodizio(int $dia, int $alvo, int $n): int
{
    $f = (($dia - $alvo) % $n + $n) % $n;
    $t = (($alvo - $dia) % $n + $n) % $n;
    return min(2 * $f, 2 * $t + 1);
}

function combinacoes(array $itens, int $k): array
{
    if ($k === 0) return [[]];
    $o = [];
    for ($i = 0; $i <= count($itens) - $k; $i++) {
        foreach (combinacoes(array_slice($itens, $i + 1), $k - 1) as $r) $o[] = array_merge([$itens[$i]], $r);
    }
    return $o;
}

/**
 * Refaz as folgas geradas automaticamente de $de até o fim do mês de $ate.
 * Mantém: folgas anteriores a $de, folgas marcadas pelo admin ('m') e bloqueios.
 */
function gerar(array &$dados, int $de, int $ate): array
{
    $ate = fim_do_mes($ate);
    $kde = iso($de);
    $avisos = [];
    foreach ($dados['funcionarios'] as $f) {
        $l = $dados['folgas'][$f['id']] ?? [];
        $dados['folgas'][$f['id']] = array_filter($l, fn($tipo, $k) => $k < $kde || $tipo === 'm', ARRAY_FILTER_USE_BOTH);
    }
    if ($ate > dn($dados['config']['gerado_ate'])) $dados['config']['gerado_ate'] = iso($ate);
    $cal = new Calendario($dados);
    $ordem = array_keys($cal->func);

    for ($seg = segunda($de); $seg <= $ate; $seg += 7) {
        $dom = $seg + 6;
        $R = $cal->regra($dom);
        $semana = range($seg, $dom);
        $nRod = $R['domingo_aberto'] ? 7 : 6;
        $mesDom = mes_de($dom);

        $tarefas = [];
        foreach ($ordem as $i => $id) {
            $ferias = false; $ativos = 0; $tem = 0; $cands = [];
            foreach ($semana as $x) {
                if ($cal->emFerias($id, $x)) $ferias = true;
                if ($cal->empregado($id, $x) && $cal->regra($x)['desde'] === $R['desde']) $ativos++;
                $b = $cal->base($id, $x);
                if (($b === 'd' && !$cal->temFolga($id, $x)) || ($cal->temFolga($id, $x) && in_array($b, ['t', 'h', 'd'], true))) $tem++;
                if ($x < $de || $cal->regra($x)['desde'] !== $R['desde'] || $cal->temFolga($id, $x) || isset($cal->bloq[$id][iso($x)])) continue;
                if ($b === 't' || ($b === 'h' && $R['folga_em_feriado'])) $cands[] = $x;
            }
            $precisa = $R['folgas_semana'] - $tem;
            if ($ferias || $ativos < 3 || $precisa <= 0) continue;

            // domingo aberto: cota mensal por sexo
            $domObrig = false; $domProib = false; $domPeso = 0.0;
            if ($R['domingo_aberto'] && in_array($dom, $cands, true)) {
                $sx = $cal->sexo($id);
                $feitos = $cal->domingosDescanso($id, $mesDom);
                $restantes = count($cal->domingosDisponiveis($id, $mesDom, $dom));
                $disp = count($cal->domingosDisponiveis($id, $mesDom)) + $feitos;
                $min = min($R['domingos_min'][$sx], $disp);
                $falta = $min - $feitos;
                if ($feitos >= $R['domingos_max'][$sx]) $domProib = true;
                elseif ($falta > 0 && $falta >= $restantes) $domObrig = true;
                elseif ($falta > 0) $domPeso = 6.0 * $falta / max(1, $restantes);
            }

            // alvo do rodízio: dias de folga da semana anterior + 1
            $ant = [];
            foreach (range($seg - 7, $seg - 1) as $y) if ($cal->temFolga($id, $y)) $ant[] = dsem($y);
            if (!$ant) {
                foreach (range($seg - 14, $seg - 8) as $y) if ($cal->temFolga($id, $y)) $ant[] = (dsem($y) + 1) % 7;
            }
            $alvos = array_map(fn($w) => ($w + 1) % $nRod, $ant);
            if (!$alvos) $alvos = [($i * 2 + intdiv($i, 3)) % $nRod];
            while (count($alvos) < $precisa) $alvos[] = (end($alvos) + 3) % $nRod;
            sort($alvos);
            $tarefas[] = compact('i', 'id', 'cands', 'precisa', 'domObrig', 'domProib', 'domPeso', 'alvos');
        }
        usort($tarefas, fn($a, $b) => [$b['domObrig'], $a['i']] <=> [$a['domObrig'], $b['i']]);

        foreach ($tarefas as $t) {
            $id = $t['id'];
            $k = min($t['precisa'], count($t['cands']));
            $escolha = null;
            // níveis de exigência: 3 tudo · 2 sem limite de dias seguidos · 1 aceita 2+ de folga no mesmo dia
            // · 0 abre mão do mínimo de domingos. Nunca deixa um dia aberto sem ninguém.
            foreach ([3, 2, 1, 0] as $rigor) {
                $melhor = null; $melhorNota = INF;
                foreach (combinacoes($t['cands'], $k) as $comb) {
                    $temDom = in_array($dom, $comb, true);
                    if ($temDom && $t['domProib']) continue;
                    if ($rigor >= 1 && $t['domObrig'] && !$temDom) continue;
                    $extra = array_fill_keys(array_map('iso', $comb), true);
                    $ok = true;
                    foreach ($comb as $x) {
                        $feriado = isset($cal->fer[iso($x)]);
                        if (!$feriado) {
                            $resta = $cal->emServico($x, $id);
                            $minimo = $rigor >= 1 ? max(1, $R['min_em_servico']) : 1;
                            if ($resta < $minimo) { $ok = false; break; }
                            if ($rigor >= 2 && count($cal->folgasNoDia($x)) >= $R['max_folgas_mesmo_dia']) { $ok = false; break; }
                        }
                        if ($rigor >= 3 && $cal->sequenciaDescanso($id, $x, $extra) > $R['max_descanso_seguido']) { $ok = false; break; }
                    }
                    if (!$ok) continue;
                    // nota: distância do rodízio (+ peso de domingo)
                    $ws = array_map(fn($x) => min(dsem($x), $nRod - 1), $comb);
                    sort($ws);
                    $nota = 0;
                    foreach ($ws as $j => $w) $nota += dist_rodizio($w, $t['alvos'][$j] ?? $t['alvos'][0], $nRod);
                    if ($temDom) $nota -= $t['domPeso'];
                    if ($rigor < 3) foreach ($comb as $x) $nota += 0.5 * max(0, $cal->sequenciaDescanso($id, $x, $extra) - $R['max_descanso_seguido']);
                    if ($rigor < 2) foreach ($comb as $x) $nota += 3 * count($cal->folgasNoDia($x));
                    if ($nota < $melhorNota) { $melhorNota = $nota; $melhor = $comb; }
                }
                if ($melhor !== null) { $escolha = $melhor; break; }
            }
            if ($escolha === null || count($escolha) < $t['precisa']) {
                $avisos[] = $cal->func[$id]['nome'] . ': faltou ' . ($t['precisa'] - count($escolha ?? [])) . ' folga(s) na semana de ' . br($seg);
            }
            foreach ($escolha ?? [] as $x) {
                $cal->folgas[$id][iso($x)] = 'a';
                $dados['folgas'][$id][iso($x)] = 'a';
            }
        }
    }
    foreach ($dados['folgas'] as $id => $l) { ksort($l); $dados['folgas'][$id] = $l; }
    return $avisos;
}

// =================================================================== validação

function problemas(array $dados, ?int $desde = null): array
{
    $cal = new Calendario($dados);
    $ini = max($desde ?? $cal->inicio, $cal->inicio);
    $fim = $cal->geradoAte;
    $out = [];
    $add = function (string $nivel, int $x, string $txt) use (&$out) { $out[] = ['nivel' => $nivel, 'data' => iso($x), 'texto' => $txt]; };
    for ($x = $ini; $x <= $fim; $x++) {
        $R = $cal->regra($x);
        if (isset($cal->fer[iso($x)])) continue;
        $ativos = 0;
        foreach ($cal->func as $id => $_) if ($cal->base($id, $x) === 't') $ativos++;
        if (!$ativos) continue;
        $serv = $cal->emServico($x);
        if ($serv === 0) $add('erro', $x, br($x) . ': ninguém em serviço');
        elseif ($serv < $R['min_em_servico']) $add('aviso', $x, br($x) . ": só $serv em serviço (mínimo {$R['min_em_servico']})");
        $fol = $cal->folgasNoDia($x);
        if (count($fol) > $R['max_folgas_mesmo_dia']) {
            $add('aviso', $x, br($x) . ': ' . count($fol) . ' de folga no mesmo dia (' . implode(', ', array_map([$cal, 'nome'], $fol)) . ')');
        }
        foreach ($fol as $id) {
            if ($cal->sequenciaDescanso($id, $x) > $R['max_descanso_seguido'] && !$cal->descansa($id, $x - 1)) {
                $add('aviso', $x, $cal->nome($id) . ': ' . $cal->sequenciaDescanso($id, $x) . ' dias seguidos de descanso a partir de ' . br($x) . " (limite {$R['max_descanso_seguido']})");
            }
        }
    }
    for ($seg = segunda($ini); $seg <= $fim; $seg += 7) {
        $dom = $seg + 6;
        $R = $cal->regra($dom);
        foreach ($cal->func as $id => $_) {
            $ferias = false; $ativos = 0; $tem = 0;
            for ($x = $seg; $x <= $dom; $x++) {
                if ($cal->emFerias($id, $x)) $ferias = true;
                if ($cal->empregado($id, $x) && $cal->regra($x)['desde'] === $R['desde']) $ativos++;
                $b = $cal->base($id, $x);
                if (($b === 'd' && !$cal->temFolga($id, $x)) || ($cal->temFolga($id, $x) && in_array($b, ['t', 'h', 'd'], true))) $tem++;
            }
            if ($ferias || $ativos < 3 || $dom > $fim) continue;
            if ($tem < $R['folgas_semana']) $add('aviso', $seg, $cal->nome($id) . ": $tem de {$R['folgas_semana']} descansos na semana de " . br($seg));
            if ($tem > $R['folgas_semana']) $add('aviso', $seg, $cal->nome($id) . ": $tem descansos na semana de " . br($seg) . " (regra: {$R['folgas_semana']})");
            if (!$R['folga_em_feriado']) {
                for ($x = $seg; $x <= $dom; $x++) if ($cal->temFolga($id, $x) && isset($cal->fer[iso($x)])) {
                    $add('aviso', $x, $cal->nome($id) . ': folga caiu no feriado de ' . br($x));
                }
            }
        }
    }
    // cota de domingos por mês
    $meses = [];
    for ($x = $ini; $x <= $fim; $x = fim_do_mes($x) + 1) $meses[] = mes_de($x);
    foreach ($meses as $mes) {
        $doms = $cal->domingosDoMes($mes);
        $abertos = array_filter($doms, fn($x) => $cal->regra($x)['domingo_aberto']);
        if (!$abertos || fim_do_mes(dn("$mes-01")) > $fim) continue;
        $R = $cal->regra(end($abertos));
        foreach ($cal->func as $id => $_) {
            $sx = $cal->sexo($id);
            $feitos = $cal->domingosDescanso($id, $mes);
            $disp = count($cal->domingosDisponiveis($id, $mes)) + $feitos;
            $min = min($R['domingos_min'][$sx], $disp);
            if (!$disp) continue;
            if ($feitos < $min) $add('aviso', dn("$mes-01"), $cal->nome($id) . ": $feitos domingo(s) de folga em " . gmdate('m/Y', dn("$mes-01") * 86400) . " (mínimo $min para $sx)");
            if ($feitos > $R['domingos_max'][$sx]) $add('aviso', dn("$mes-01"), $cal->nome($id) . ": $feitos domingos de folga em " . gmdate('m/Y', dn("$mes-01") * 86400) . " (máximo {$R['domingos_max'][$sx]})");
        }
    }
    usort($out, fn($a, $b) => strcmp($a['data'], $b['data']));
    return $out;
}

/** [erros, avisos, forcavel] ao pôr folga em $x tirando as folgas $sem (iso[]). */
function avaliar_folga(array $dados, string $id, int $x, array $sem): array
{
    $cal = new Calendario($dados);
    $R = $cal->regra($x);
    $b = $cal->base($id, $x);
    $nomes = ['n' => 'fora do quadro', 'v' => 'férias'];
    if (isset($nomes[$b])) return [[br($x) . ' não pode ser folga: ' . $nomes[$b] . '.'], [], false];
    if ($b === 'h' && !$R['folga_em_feriado']) return [[br($x) . ' é feriado e a regra atual não permite folga em feriado.'], [], false];
    foreach ($sem as $s) unset($cal->folgas[$id][$s]);
    $k = iso($x);
    $cal->folgas[$id][$k] = 'm';
    $erros = []; $avisos = [];
    if ($b === 't') {
        $serv = $cal->emServico($x);
        if ($serv < 1) $erros[] = 'Ninguém ficaria em serviço em ' . br($x) . '.';
        elseif ($serv < $R['min_em_servico']) $avisos[] = "Só $serv ficaria(m) em serviço (mínimo {$R['min_em_servico']}).";
        $outros = array_map([$cal, 'nome'], array_filter($cal->folgasNoDia($x), fn($o) => $o !== $id));
        if (count($outros) + 1 > $R['max_folgas_mesmo_dia']) $avisos[] = implode(', ', $outros) . ' também folga em ' . br($x) . '.';
        $seq = $cal->sequenciaDescanso($id, $x);
        if ($seq > $R['max_descanso_seguido']) $avisos[] = "Forma $seq dias seguidos de descanso (limite {$R['max_descanso_seguido']}).";
    } elseif ($b === 'd') {
        $avisos[] = 'Folga no domingo de descanso: mantém a cor de folga.';
    } else {
        $avisos[] = 'Folga em feriado: não gera folga extra.';
    }
    if (dsem($x) === 6) {
        $sx = $cal->sexo($id);
        $n = $cal->domingosDescanso($id, mes_de($x));
        if ($n > $R['domingos_max'][$sx]) $avisos[] = "Passa do máximo de {$R['domingos_max'][$sx]} domingos de folga no mês.";
    }
    $tem = 0;
    for ($y = segunda($x); $y < segunda($x) + 7; $y++) {
        $bb = $cal->base($id, $y);
        if ($bb === 'd' || ($cal->temFolga($id, $y) && in_array($bb, ['t', 'h', 'd'], true))) $tem++;
    }
    if ($tem > $R['folgas_semana']) $avisos[] = "Fica com $tem descansos nesta semana (regra: {$R['folgas_semana']}).";
    return [$erros, $avisos, true];
}

// =================================================================== dados iniciais

/** Instalação vazia: cada empresa cadastra suas regras, feriados e colaboradores. */
function dados_iniciais(): array
{
    $inicio = date('Y-m-01');
    return [
        'versao' => 2,
        'config' => [
            'inicio' => $inicio,
            'gerado_ate' => iso(fim_do_mes(soma_meses(hoje(), 3))),
            'meses_a_frente' => 3,
            'atualizado_em' => date('Y-m-d\TH:i:s'),
            'marca' => ['empresa' => 'Minha Empresa', 'subtitulo' => 'Recursos Humanos',
                        'cor' => '#F08E00', 'logo' => ''],
        ],
        'regras' => [['desde' => $inicio] + REGRA_PADRAO],
        'funcionarios' => [],
        'ferias' => [],
        'folgas' => [],
        'bloqueios' => [],
        'feriados' => ['fixos' => [], 'sexta_santa' => false, 'extras' => [], 'removidos' => []],
    ];
}
