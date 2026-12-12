<?php
declare(strict_types=1);
/* Rotas da API (chamada por public_html/escala/api.php). */

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/pdf.php';

define('ARQ_ACESSOS', DADOS_DIR . '/acessos.log');
const URL_VERSAO = 'https://raw.githubusercontent.com/gustavo-gnrede/escala-5x2/main/VERSION';
const URL_ATUALIZAR = 'https://github.com/gustavo-gnrede/escala-5x2/blob/main/README.md#atualizar';

/** Consulta somente o arquivo público de versão; nenhuma informação da instalação é enviada. */
function estado_atualizacao(): array
{
    $arquivoVersao = is_file(APP_DIR . '/VERSION') ? APP_DIR . '/VERSION' : dirname(APP_DIR) . '/VERSION';
    $instalada = trim((string)@file_get_contents($arquivoVersao));
    if (!preg_match('/^\d+\.\d+\.\d+$/', $instalada)) $instalada = 'desconhecida';
    $ctx = stream_context_create(['http' => ['timeout' => 4, 'follow_location' => 0,
        'header' => "User-Agent: PortalDeEscalas/1.0\r\nAccept: text/plain\r\n"]]);
    $resposta = @file_get_contents(URL_VERSAO . '?check=' . time(), false, $ctx);
    $publicada = is_string($resposta) ? trim($resposta) : '';
    if (!preg_match('/^\d+\.\d+\.\d+$/', $publicada)) $publicada = null;
    return ['instalada' => $instalada, 'publicada' => $publicada,
            'nova' => $publicada !== null && $instalada !== 'desconhecida' && version_compare($publicada, $instalada, '>'),
            'url' => URL_ATUALIZAR];
}

/** Registra a consulta do colaborador (sucesso ou CPF não encontrado). Nunca guarda o CPF inteiro. */
function registrar_acesso(?array $f, string $cpf): void
{
    $ua = substr(preg_replace('/[\x00-\x1F\x7F]/', '', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 200);
    $l = json_encode(['em' => date('Y-m-d\TH:i:s'), 'ip' => ip(), 'ok' => $f !== null,
                      'func' => $f['id'] ?? null, 'nome' => $f['nome'] ?? null,
                      'cpf' => $f ? null : '***.***.**' . substr($cpf, 8, 1) . '-' . substr($cpf, 9, 2),
                      'ua' => $ua], JSON_UNESCAPED_UNICODE) . "\n";
    $novo = !is_file(ARQ_ACESSOS);
    file_put_contents(ARQ_ACESSOS, $l, FILE_APPEND | LOCK_EX);
    if ($novo) chmod(ARQ_ACESSOS, 0600);
    // mantém o arquivo abaixo de ~5 MB (descarta os mais antigos)
    if (filesize(ARQ_ACESSOS) > 5_000_000) {
        $linhas = file(ARQ_ACESSOS);
        file_put_contents(ARQ_ACESSOS, implode('', array_slice($linhas, -20000)), LOCK_EX);
    }
}

function mes_param(string $k): string
{
    $v = $_GET[$k] ?? '';
    if (!is_string($v) || !preg_match('/^(20[2-3]\d)-(0[1-9]|1[0-2])$/', $v)) throw new Erro("Mês inválido em $k.");
    return $v;
}

const CAMPOS_REGRA = ['nome', 'folgas_semana', 'domingo_aberto', 'folga_em_feriado', 'max_descanso_seguido',
                      'max_folgas_mesmo_dia', 'min_em_servico', 'domingos_min', 'domingos_max', 'horas_dia', 'horario'];

function achar_func(array $dados, string $id): int
{
    foreach ($dados['funcionarios'] as $i => $f) if ($f['id'] === $id) return $i;
    throw new Erro('Colaborador não encontrado.', 404);
}

function amanha(): int { return hoje() + 1; }

/** Refaz automaticamente a partir de $de (nunca antes de amanhã). */
function regerar(array &$dados, int $de): array
{
    $de = max(segunda($de), amanha());
    return gerar($dados, $de, dn($dados['config']['gerado_ate']));
}

/** Mantém sempre N meses gerados à frente. */
function garantir_horizonte(array &$dados): bool
{
    $n = (int)($dados['config']['meses_a_frente'] ?? 3);
    $alvo = fim_do_mes(soma_meses(hoje(), $n));
    $ate = dn($dados['config']['gerado_ate']);
    if ($ate >= $alvo) return false;
    gerar($dados, $ate + 1, $alvo);
    return true;
}

function regras_publicas(array $dados): array
{
    $o = [];
    foreach ($dados['regras'] as $r) $o[] = ['desde' => $r['desde']] + normalizar_regra($r);
    usort($o, fn($a, $b) => strcmp($a['desde'], $b['desde']));
    return $o;
}

function marca(array $dados): array
{
    $m = $dados['config']['marca'] ?? [];
    return ['empresa' => $m['empresa'] ?? 'Minha Empresa', 'subtitulo' => $m['subtitulo'] ?? '', 'cor' => $m['cor'] ?? '#F08E00'];
}

// ================================================================= visões

function escala_colaborador(array $dados, string $cpf): ?array
{
    foreach ($dados['funcionarios'] as $f) {
        if (!hash_equals($f['cpf'], $cpf)) continue;
        $cal = new Calendario($dados);
        $ini = $cal->inicio;
        if (!empty($f['admissao'])) $ini = max($ini, dn(substr($f['admissao'], 0, 8) . '01'));
        $fim = $cal->geradoAte;
        if (!empty($f['desligamento'])) $fim = min($fim, fim_do_mes(dn($f['desligamento'])));
        return [
            'nome' => $cal->nome($f['id']),
            '_func' => ['id' => $f['id'], 'nome' => $f['nome']],
            'inicio' => iso($ini),
            'dias' => $cal->faixa($f['id'], $ini, $fim),
            'feriados' => feriados($dados, $ini, $fim),
            'regras' => array_map(fn($r) => array_intersect_key($r, array_flip(['desde', 'nome', 'horas_dia', 'horario', 'domingo_aberto'])), regras_publicas($dados)),
            'atualizado_em' => $dados['config']['atualizado_em'] ?? '',
        ];
    }
    return null;
}

function estado_admin(array $dados): array
{
    $cal = new Calendario($dados);
    $tipos = [];
    foreach ($dados['folgas'] as $id => $l) $tipos[$id] = array_keys(array_filter($l, fn($t) => $t === 'm'));
    return [
        'config' => $dados['config'],
        'regras' => regras_publicas($dados),
        'funcionarios' => array_map(fn($f) => $f + ['dias' => $cal->faixa($f['id'])], $dados['funcionarios']),
        'manuais' => $tipos,
        'bloqueios' => $dados['bloqueios'] ?? new stdClass(),
        'ferias' => $dados['ferias'],
        'feriados' => feriados($dados, $cal->inicio, $cal->geradoAte),
        'feriados_cfg' => $dados['feriados'],
        'proximos_feriados' => feriados($dados, hoje() - 31, dn((ano($cal->geradoAte) + 1) . '-12-31')),
        'problemas' => problemas($dados, hoje()),
        'hoje' => iso(hoje()),
    ];
}

// ================================================================= ações admin

function int_entre($v, int $a, int $b, string $campo): int
{
    if (!is_int($v) && !(is_string($v) && ctype_digit($v))) throw new Erro("Número inválido em $campo.");
    $v = (int)$v;
    if ($v < $a || $v > $b) throw new Erro("$campo deve ficar entre $a e $b.");
    return $v;
}

function hora_valida(string $h, string $campo): string
{
    if ($h === '') return '';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $h)) throw new Erro("Horário inválido em $campo.");
    return $h;
}

function ler_regra(array $c): array
{
    $r = [];
    $r['nome'] = txt($c, 'nome', 60);
    $r['folgas_semana'] = int_entre($c['folgas_semana'] ?? null, 1, 3, 'Folgas por semana');
    $r['domingo_aberto'] = (bool)($c['domingo_aberto'] ?? false);
    $r['folga_em_feriado'] = (bool)($c['folga_em_feriado'] ?? true);
    $r['max_descanso_seguido'] = int_entre($c['max_descanso_seguido'] ?? null, 1, 4, 'Dias de descanso seguidos');
    $r['max_folgas_mesmo_dia'] = int_entre($c['max_folgas_mesmo_dia'] ?? null, 1, 50, 'Folgas no mesmo dia');
    $r['min_em_servico'] = int_entre($c['min_em_servico'] ?? null, 0, 50, 'Mínimo em serviço');
    foreach (['domingos_min' => 'mínimo', 'domingos_max' => 'máximo'] as $k => $rot) {
        $v = is_array($c[$k] ?? null) ? $c[$k] : [];
        foreach (['Feminino', 'Masculino', 'Outro'] as $sx) $r[$k][$sx] = int_entre($v[$sx] ?? null, 0, 5, "Domingos $rot ($sx)");
    }
    foreach (['Feminino', 'Masculino', 'Outro'] as $sx) {
        if ($r['domingos_min'][$sx] > $r['domingos_max'][$sx]) throw new Erro("Domingos: mínimo maior que o máximo ($sx).");
    }
    $hd = $c['horas_dia'] ?? null;
    if ($hd === null || $hd === '') $r['horas_dia'] = null;
    elseif (is_numeric($hd) && $hd > 0 && $hd <= 12) $r['horas_dia'] = round((float)$hd, 4);
    else throw new Erro('Horas por dia inválidas.');
    $h = is_array($c['horario'] ?? null) ? $c['horario'] : [];
    foreach (['entrada', 'almoco', 'retorno', 'saida'] as $k) $r['horario'][$k] = hora_valida(is_string($h[$k] ?? '') ? ($h[$k] ?? '') : '', $k);
    return $r;
}

/** Aplica a ação em $dados. Retorna [resumo para auditoria, extra para a resposta]. */
function acao_admin(string $tipo, array $c, array &$dados): array
{
    $dados['bloqueios'] ??= [];
    $nomeF = fn(string $id) => $dados['funcionarios'][achar_func($dados, $id)]['nome'];

    switch ($tipo) {
        case 'folga': {
            $id = txt($c, 'func', 20);
            $i = achar_func($dados, $id);
            $x = data_de($c, 'data');
            $k = iso($x);
            $op = txt($c, 'op', 10);
            $nome = $dados['funcionarios'][$i]['nome'];
            $dados['folgas'][$id] ??= [];
            $bl = array_fill_keys($dados['bloqueios'][$id] ?? [], true);
            if ($op === 'marcar') {
                $sub = array_values(array_filter((array)($c['substituir'] ?? []), 'is_string'));
                $semana = array_map('iso', range(segunda($x), segunda($x) + 6));
                $sub = array_values(array_intersect($sub, $semana, array_keys($dados['folgas'][$id])));
                [$erros, $avisos, $forcavel] = avaliar_folga($dados, $id, $x, $sub);
                if ($erros && !($forcavel && !empty($c['forcar']))) throw new Erro(implode(' ', $erros), 409, ['forcavel' => $forcavel]);
                foreach ($sub as $s) { unset($dados['folgas'][$id][$s]); $bl[$s] = true; }
                $dados['folgas'][$id][$k] = 'm';
                unset($bl[$k]);
                ksort($dados['folgas'][$id]);
                $dados['bloqueios'][$id] = array_keys($bl);
                $de = $sub ? ' (no lugar de ' . implode(', ', array_map(fn($s) => br(dn($s)), $sub)) . ')' : '';
                return ["folga marcada: $nome em " . br($x) . $de, ['avisos' => array_merge($avisos, $erros)]];
            }
            if ($op === 'tirar') {
                if (!isset($dados['folgas'][$id][$k])) throw new Erro('Esse dia não é folga.');
                unset($dados['folgas'][$id][$k]);
                $bl[$k] = true;
                $dados['bloqueios'][$id] = array_keys($bl);
                $av = !empty($c['regerar']) ? regerar($dados, $x) : [];
                return ["folga retirada: $nome em " . br($x) . (!empty($c['regerar']) ? ' (gerador escolheu outro dia)' : ''), ['avisos' => $av]];
            }
            if ($op === 'auto') {
                unset($bl[$k]);
                $dados['bloqueios'][$id] = array_keys($bl);
                if (($dados['folgas'][$id][$k] ?? '') === 'm') unset($dados['folgas'][$id][$k]);
                foreach (range(segunda($x), segunda($x) + 6) as $y) {
                    if (($dados['folgas'][$id][iso($y)] ?? '') === 'm') unset($dados['folgas'][$id][iso($y)]);
                    unset($bl[iso($y)]);
                }
                $dados['bloqueios'][$id] = array_keys($bl);
                $av = regerar($dados, $x);
                return ["semana devolvida ao gerador: $nome, semana de " . br(segunda($x)), ['avisos' => $av]];
            }
            throw new Erro('Operação inválida.');
        }

        case 'regerar': {
            $de = data_de($c, 'de');
            $av = regerar($dados, $de);
            return ['escala refeita a partir de ' . br(max(segunda($de), amanha())), ['avisos' => $av]];
        }

        case 'config': {
            $n = int_entre($c['meses_a_frente'] ?? null, 1, 12, 'Meses à frente');
            $dados['config']['meses_a_frente'] = $n;
            return ["gerar sempre $n meses à frente", []];
        }

        case 'regra_salvar': {
            $desde = data_de($c, 'desde');
            if ($desde < dn($dados['config']['inicio'])) throw new Erro('A regra não pode começar antes do início da escala.');
            $r = ['desde' => iso($desde)] + ler_regra($c);
            $novo = true;
            foreach ($dados['regras'] as $j => $o) if ($o['desde'] === iso($desde)) { $dados['regras'][$j] = $r; $novo = false; }
            if ($novo) $dados['regras'][] = $r;
            usort($dados['regras'], fn($a, $b) => strcmp($a['desde'], $b['desde']));
            $av = regerar($dados, $desde);
            return [($novo ? 'nova regra' : 'regra alterada') . " \"{$r['nome']}\" a partir de " . br($desde), ['avisos' => $av]];
        }

        case 'regra_remover': {
            $desde = txt($c, 'desde', 10);
            if (count($dados['regras']) < 2 || $dados['regras'][0]['desde'] === $desde) throw new Erro('A primeira regra não pode ser removida.');
            $antes = count($dados['regras']);
            $dados['regras'] = array_values(array_filter($dados['regras'], fn($r) => $r['desde'] !== $desde));
            if (count($dados['regras']) === $antes) throw new Erro('Regra não encontrada.', 404);
            $av = regerar($dados, dn($desde));
            return ['regra removida (desde ' . br(dn($desde)) . ')', ['avisos' => $av]];
        }

        case 'marca': {
            $cor = txt($c, 'cor', 7);
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) throw new Erro('Cor inválida.');
            $dados['config']['marca']['empresa'] = txt($c, 'empresa', 60);
            $dados['config']['marca']['subtitulo'] = txt($c, 'subtitulo', 100, false);
            $dados['config']['marca']['cor'] = strtoupper($cor);
            return ['marca alterada', []];
        }

        case 'logo': {
            $b64 = $c['imagem'] ?? null;
            if (!is_string($b64) || strlen($b64) > 1_400_000) throw new Erro('Imagem grande demais (máx. 1 MB).');
            $bin = base64_decode($b64, true);
            if ($bin === false) throw new Erro('Imagem inválida.');
            $info = @getimagesizefromstring($bin);
            $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if (!$info || !$ext || $info[0] > 4000 || $info[1] > 4000) throw new Erro('Envie PNG, JPG ou WEBP (até 4000 px).');
            $arq = 'logo-' . bin2hex(random_bytes(4)) . '.' . $ext;
            file_put_contents(DADOS_DIR . '/' . $arq, $bin);
            chmod(DADOS_DIR . '/' . $arq, 0600);
            $velho = $dados['config']['marca']['logo'] ?? '';
            if ($velho && preg_match('/^logo-[0-9a-f]{8}\.(png|jpg|webp)$/', $velho)) @unlink(DADOS_DIR . '/' . $velho);
            $dados['config']['marca']['logo'] = $arq;
            return ['logo alterado', []];
        }

        case 'func_salvar': {
            $id = is_string($c['id'] ?? null) ? $c['id'] : '';
            $nome = mb_strtoupper(preg_replace('/\s+/', ' ', txt($c, 'nome', 80)), 'UTF-8');
            if (mb_strlen($nome) < 3) throw new Erro('Nome muito curto.');
            $cpf = so_digitos(txt($c, 'cpf', 14));
            if (!cpf_valido($cpf)) throw new Erro('CPF inválido.');
            $sexo = txt($c, 'sexo', 20);
            if (!in_array($sexo, ['Feminino', 'Masculino', 'Outro'], true)) throw new Erro('Sexo inválido.');
            $adm = data_de($c, 'admissao', $id === '');
            foreach ($dados['funcionarios'] as $o) if ($o['cpf'] === $cpf && $o['id'] !== $id) throw new Erro('Já existe colaborador com esse CPF.');
            if ($id !== '') {
                $i = achar_func($dados, $id);
                $antes = $dados['funcionarios'][$i];
                $dados['funcionarios'][$i] = array_merge($antes, ['nome' => $nome, 'cpf' => $cpf, 'sexo' => $sexo, 'admissao' => $adm !== null ? iso($adm) : null]);
                $av = ($antes['sexo'] !== $sexo || $antes['admissao'] !== $dados['funcionarios'][$i]['admissao'])
                    ? regerar($dados, min($adm ?? amanha(), $antes['admissao'] ? dn($antes['admissao']) : amanha())) : [];
                return ["colaborador editado: $nome", ['avisos' => $av]];
            }
            $n = 1 + max(array_merge([0], array_map(fn($o) => (int)substr($o['id'], 1), $dados['funcionarios'])));
            $dados['funcionarios'][] = ['id' => "f$n", 'nome' => $nome, 'cpf' => $cpf, 'sexo' => $sexo, 'admissao' => iso($adm), 'desligamento' => null];
            $dados['folgas']["f$n"] = [];
            $av = regerar($dados, $adm);
            return ["colaborador incluído: $nome (admissão " . br($adm) . ')', ['avisos' => $av, 'id' => "f$n"]];
        }

        case 'func_desligar': {
            $id = txt($c, 'func', 20);
            $i = achar_func($dados, $id);
            $f = &$dados['funcionarios'][$i];
            $x = data_de($c, 'data', false);
            if ($x !== null && !empty($f['admissao']) && $x < dn($f['admissao'])) throw new Erro('Desligamento antes da admissão.');
            $antes = $f['desligamento'];
            $f['desligamento'] = $x !== null ? iso($x) : null;
            $nome = $f['nome'];
            unset($f);
            if ($x !== null) $dados['folgas'][$id] = array_filter($dados['folgas'][$id] ?? [], fn($k) => $k <= iso($x), ARRAY_FILTER_USE_KEY);
            $av = regerar($dados, $x ?? ($antes ? dn($antes) : amanha()));
            return [$x ? "desligamento: $nome em " . br($x) : "desligamento cancelado: $nome", ['avisos' => $av]];
        }

        case 'func_excluir': {
            $id = txt($c, 'func', 20);
            $i = achar_func($dados, $id);
            $nome = $dados['funcionarios'][$i]['nome'];
            if (mb_strtoupper(trim(txt($c, 'confirmacao', 80)), 'UTF-8') !== $nome) throw new Erro('Digite o nome completo do colaborador para confirmar.');
            array_splice($dados['funcionarios'], $i, 1);
            unset($dados['folgas'][$id], $dados['bloqueios'][$id]);
            $dados['ferias'] = array_values(array_filter($dados['ferias'], fn($v) => $v['func'] !== $id));
            $av = regerar($dados, amanha());
            return ["colaborador excluído: $nome", ['avisos' => $av]];
        }

        case 'ferias_add': {
            $id = txt($c, 'func', 20);
            $i = achar_func($dados, $id);
            $f = $dados['funcionarios'][$i];
            $ini = data_de($c, 'inicio');
            $fim = data_de($c, 'fim');
            if ($fim < $ini) throw new Erro('O fim das férias é antes do início.');
            $n = $fim - $ini + 1;
            if ($n > 30) throw new Erro('Férias com mais de 30 dias corridos.');
            if (!empty($f['admissao']) && $ini < dn($f['admissao'])) throw new Erro('Férias antes da admissão.');
            foreach ($dados['ferias'] as $v) {
                if ($v['func'] === $id && !($fim < dn($v['inicio']) || $ini > dn($v['fim']))) throw new Erro('Já existem férias nesse período para este colaborador.');
            }
            $avisos = [];
            if ($n < 5) $avisos[] = 'Pela CLT nenhum período de férias pode ter menos de 5 dias corridos.';
            $fer = feriados($dados, $ini, $ini + 2);
            $cal = new Calendario($dados);
            for ($y = $ini + 1; $y <= $ini + 2; $y++) {
                if (isset($fer[iso($y)]) || $cal->base($id, $y) === 'd') { $avisos[] = 'CLT art. 134 §3º: as férias não podem começar nos 2 dias que antecedem feriado ou dia de repouso.'; break; }
            }
            foreach ($dados['ferias'] as $o) {
                if ($o['func'] !== $id && !($fim < dn($o['inicio']) || $ini > dn($o['fim']))) $avisos[] = $cal->nome($o['func']) . ' também está de férias em parte desse período.';
            }
            $nid = 1 + max(array_merge([0], array_map(fn($v) => (int)substr($v['id'], 1), $dados['ferias'])));
            $dados['ferias'][] = ['id' => "v$nid", 'func' => $id, 'inicio' => iso($ini), 'fim' => iso($fim)];
            usort($dados['ferias'], fn($a, $b) => strcmp($a['inicio'], $b['inicio']));
            $avisos = array_merge($avisos, regerar($dados, $ini));
            return ["férias: {$f['nome']} de " . br($ini) . ' a ' . br($fim) . " ($n dias)", ['avisos' => $avisos]];
        }

        case 'ferias_remover': {
            $vid = txt($c, 'id', 20);
            $v = null;
            foreach ($dados['ferias'] as $j => $o) if ($o['id'] === $vid) { $v = $o; array_splice($dados['ferias'], $j, 1); break; }
            if (!$v) throw new Erro('Férias não encontradas.', 404);
            $av = regerar($dados, dn($v['inicio']));
            return ['férias removidas: ' . $nomeF($v['func']) . ' de ' . br(dn($v['inicio'])) . ' a ' . br(dn($v['fim'])), ['avisos' => $av]];
        }

        case 'feriado_add': {
            $x = data_de($c, 'data');
            $nome = txt($c, 'nome', 80);
            $fc = &$dados['feriados'];
            if (!empty($c['anual'])) {
                $fc['fixos'][gmdate('m-d', $x * 86400)] = $nome;
                $fc['removidos'] = array_values(array_filter($fc['removidos'], fn($r) => substr($r, 5) !== gmdate('m-d', $x * 86400)));
            } else {
                $fc['extras'][iso($x)] = $nome;
                $fc['removidos'] = array_values(array_filter($fc['removidos'], fn($r) => $r !== iso($x)));
            }
            unset($fc);
            $av = regerar($dados, $x);
            return ['feriado incluído: ' . br($x) . " $nome" . (!empty($c['anual']) ? ' (todo ano)' : ''), ['avisos' => $av]];
        }

        case 'feriado_remover': {
            $x = data_de($c, 'data');
            $fc = &$dados['feriados'];
            $md = gmdate('m-d', $x * 86400);
            if (!empty($c['anual']) && isset($fc['fixos'][$md])) unset($fc['fixos'][$md]);
            elseif (isset($fc['extras'][iso($x)])) unset($fc['extras'][iso($x)]);
            elseif (!in_array(iso($x), $fc['removidos'], true)) $fc['removidos'][] = iso($x);
            unset($fc);
            $av = regerar($dados, $x);
            return ['feriado removido: ' . br($x) . (!empty($c['anual']) ? ' (todo ano)' : ''), ['avisos' => $av]];
        }

        case 'sexta_santa': {
            $dados['feriados']['sexta_santa'] = (bool)($c['ativo'] ?? true);
            $av = regerar($dados, amanha());
            return ['Sexta-feira Santa ' . ($dados['feriados']['sexta_santa'] ? 'ativada' : 'desativada'), ['avisos' => $av]];
        }
    }
    throw new Erro('Ação desconhecida.', 404);
}

// ================================================================= roteador

function rodar_api(): void
{
    cabecalhos_seguranca();
    preparar_pasta();
    $rota = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    try {
        if ($metodo === 'GET' && $rota === 'marca') {
            header('Cache-Control: no-cache');
            responder_json(200, marca(ler_json(ARQ_DADOS)));
            return;
        }
        if ($metodo === 'GET' && $rota === 'logo') {
            $l = ler_json(ARQ_DADOS)['config']['marca']['logo'] ?? '';
            $arq = preg_match('/^logo(-[0-9a-f]{8})?\.(png|jpg|webp)$/', $l) ? DADOS_DIR . '/' . $l : '';
            if (!$arq || !is_file($arq)) $arq = is_file(APP_DIR . '/logo.png') ? APP_DIR . '/logo.png' : APP_DIR . '/logo.svg';
            $tipo = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'][pathinfo($arq, PATHINFO_EXTENSION)];
            header("Content-Type: $tipo");
            header('Cache-Control: public, max-age=300');
            readfile($arq);
            return;
        }
        if ($metodo === 'GET' && $rota === 'demo' && demo_ativo()) {
            require_once __DIR__ . '/demo.php';
            responder_json(200, escala_demo());
            return;
        }
        if ($metodo === 'POST' && $rota === 'minha-escala') {
            $ip = ip();
            $espera = max(limite('cpf', $ip, 'ver'), limite('cpfg', '*', 'ver'));
            if ($espera) throw new Erro('Muitas tentativas. Tente de novo em ' . max(1, intdiv($espera, 60)) . ' min.', 429);
            $cpf = so_digitos(txt(corpo_json(), 'cpf', 14));
            if (demo_ativo() && $cpf === '00000000000') {
                require_once __DIR__ . '/demo.php';
                responder_json(200, escala_demo());
                return;
            }
            if (!cpf_valido($cpf)) throw new Erro('CPF inválido. Confira os números.');
            $r = com_trava(function () use ($cpf) {
                $d = ler_json(ARQ_DADOS);
                if (garantir_horizonte($d)) salvar_dados($d);
                return escala_colaborador($d, $cpf);
            });
            registrar_acesso($r['_func'] ?? null, $cpf);
            if (!$r) {
                limite('cpf', $ip, 'falha', 6, 900, 600);
                limite('cpfg', '*', 'falha', 200, 3600, 600);
                usleep(400000);
                throw new Erro('CPF não encontrado na escala. Fale com o RH.', 404);
            }
            limite('cpf', $ip, 'ok');
            unset($r['_func']);
            responder_json(200, $r);
            return;
        }
        if ($metodo === 'POST' && $rota === 'entrar') {
            if (!mesma_origem()) throw new Erro('Requisição recusada.', 403);
            $ip = ip();
            $espera = max(limite('adm', $ip, 'ver'), limite('admg', '*', 'ver'));
            if ($espera) throw new Erro('Acesso bloqueado por excesso de tentativas. Aguarde ' . max(1, intdiv($espera, 60)) . ' min.', 429);
            $c = corpo_json();
            $u = strtolower(txt($c, 'usuario', 60));
            $s = $c['senha'] ?? null;
            if (!is_string($s) || $s === '' || strlen($s) > 200) throw new Erro('Informe usuário e senha.');
            $admins = ler_json(ARQ_ADMIN);
            $hash = $admins[$u] ?? hash_senha(bin2hex(random_bytes(8))); // mesmo custo com usuário inexistente
            $ok = password_verify($s, $hash) && isset($admins[$u]);
            if (!$ok) {
                limite('adm', $ip, 'falha', 5, 900, 900);
                limite('admg', '*', 'falha', 30, 3600, 600);
                auditar($u, 'login falhou');
                usleep(300000);
                throw new Erro('Usuário ou senha incorretos.', 401);
            }
            limite('adm', $ip, 'ok');
            if (password_needs_rehash($hash, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
                $admins[$u] = hash_senha($s);
                gravar_json(ARQ_ADMIN, $admins);
            }
            iniciar_sessao();
            session_regenerate_id(true);
            $_SESSION['adm'] = ['usuario' => $u, 'csrf' => bin2hex(random_bytes(32)), 'criada' => time(), 'uso' => time(),
                                'versao' => versao_admin($u)];
            auditar($u, 'entrar');
            responder_json(200, ['ok' => true]);
            return;
        }
        if ($metodo === 'POST' && $rota === 'sair') {
            iniciar_sessao();
            if (!empty($_SESSION['adm']['usuario'])) auditar($_SESSION['adm']['usuario'], 'sair');
            $_SESSION = [];
            session_destroy();
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => 1, 'path' => '/', 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
            responder_json(200, ['ok' => true]);
            return;
        }
        if ($metodo === 'GET' && $rota === 'estado') {
            $s = sessao_admin(false);
            $est = com_trava(function () {
                $d = ler_json(ARQ_DADOS);
                if (garantir_horizonte($d)) salvar_dados($d);
                return estado_admin($d);
            });
            responder_json(200, $est + ['usuario' => $s['usuario'], 'csrf' => $s['csrf']]);
            return;
        }
        if ($metodo === 'GET' && $rota === 'atualizacao') {
            sessao_admin(false);
            responder_json(200, estado_atualizacao());
            return;
        }
        if ($metodo === 'GET' && $rota === 'auditoria') {
            sessao_admin(false);
            $l = is_file(ARQ_LOG) ? array_slice(file(ARQ_LOG, FILE_IGNORE_NEW_LINES), -400) : [];
            responder_json(200, array_map(fn($x) => json_decode($x, true), array_reverse($l)));
            return;
        }
        if ($metodo === 'GET' && $rota === 'pdf') {
            $s = sessao_admin(false);
            $de = mes_param('de');
            $ate = mes_param('ate');
            if ($ate < $de) throw new Erro('O mês final é anterior ao inicial.');
            if ((dn("$ate-01") - dn("$de-01")) > 370) throw new Erro('No máximo 12 meses por PDF.');
            $d = ler_json(ARQ_DADOS);
            $so = is_string($_GET['func'] ?? null) && $_GET['func'] !== '' ? $_GET['func'] : null;
            if ($so !== null) achar_func($d, $so);
            $bin = pdf_escala($d, $de, $ate, $so);
            auditar($s['usuario'], "baixar PDF da escala $de a $ate" . ($so ? " ($so)" : ''));
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="escala-' . $de . ($ate !== $de ? "-a-$ate" : '') . '.pdf"');
            header('Content-Length: ' . strlen($bin));
            echo $bin;
            return;
        }
        if ($metodo === 'GET' && $rota === 'acessos') {
            sessao_admin(false);
            $l = is_file(ARQ_ACESSOS) ? array_slice(file(ARQ_ACESSOS, FILE_IGNORE_NEW_LINES), -3000) : [];
            $itens = array_reverse(array_values(array_filter(array_map(fn($x) => json_decode($x, true), $l))));
            $resumo = [];
            foreach ($itens as $a) {
                if (!$a['ok']) continue;
                $k = $a['func'];
                $resumo[$k] ??= ['func' => $k, 'nome' => $a['nome'], 'total' => 0, 'ultimo' => $a['em'], 'ua' => $a['ua']];
                $resumo[$k]['total']++;
            }
            responder_json(200, ['acessos' => array_slice($itens, 0, 1000), 'resumo' => array_values($resumo)]);
            return;
        }
        if ($metodo === 'GET' && $rota === 'exportar') {
            $s = sessao_admin(false);
            auditar($s['usuario'], 'exportar backup');
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="escala-' . date('Y-m-d') . '.json"');
            readfile(ARQ_DADOS);
            return;
        }
        if ($metodo === 'POST' && $rota === 'senha') {
            $s = sessao_admin(true);
            $c = corpo_json();
            $atual = $c['atual'] ?? null; $nova = $c['nova'] ?? null;
            if (!is_string($atual) || !is_string($nova) || $atual === '' || strlen($nova) > 200) throw new Erro('Preencha a senha atual e a nova.');
            com_trava(function () use ($s, $atual, $nova) {
                $admins = ler_json(ARQ_ADMIN);
                if (!password_verify($atual, $admins[$s['usuario']] ?? '')) { auditar($s['usuario'], 'troca de senha recusada'); throw new Erro('Senha atual incorreta.', 403); }
                if ($p = senha_forte($nova)) throw new Erro($p);
                $admins[$s['usuario']] = hash_senha($nova);
                gravar_json(ARQ_ADMIN, $admins);
            });
            auditar($s['usuario'], 'trocar senha');
            $_SESSION = [];
            session_destroy();
            responder_json(200, ['ok' => true]);
            return;
        }
        if ($metodo === 'POST' && $rota === 'acao') {
            $s = sessao_admin(true);
            $tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '';
            $c = $tipo === 'logo' ? corpo_json_grande() : corpo_json();
            $r = com_trava(function () use ($tipo, $c, $s) {
                $d = ler_json(ARQ_DADOS);
                [$resumo, $extra] = acao_admin($tipo, $c, $d);
                garantir_horizonte($d);
                salvar_dados($d);
                auditar($s['usuario'], $resumo);
                return estado_admin($d) + $extra;
            });
            responder_json(200, $r + ['usuario' => $s['usuario'], 'csrf' => $s['csrf']]);
            return;
        }
        throw new Erro('Não encontrado.', 404);
    } catch (Erro $e) {
        responder_json($e->status, ['erro' => $e->getMessage()] + $e->extra);
    } catch (Throwable $e) {
        error_log('escala: ' . get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        responder_json(500, ['erro' => 'Erro interno. Veja o log do servidor.']);
    }
}

function corpo_json_grande(): array
{
    if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) throw new Erro('Envie JSON.', 415);
    $raw = file_get_contents('php://input', false, null, 0, 1_500_001);
    if (strlen((string)$raw) > 1_500_000) throw new Erro('Imagem grande demais (máx. 1 MB).', 413);
    $o = json_decode((string)$raw, true);
    if (!is_array($o)) throw new Erro('JSON inválido.');
    return $o;
}
