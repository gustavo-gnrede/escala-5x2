<?php
declare(strict_types=1);
/* Infraestrutura: armazenamento, segurança, sessão admin, auditoria. */

require_once __DIR__ . '/escala.php';
date_default_timezone_set('America/Belem');

define('APP_DIR', dirname(__DIR__));
define('DADOS_DIR', APP_DIR . '/dados');
define('ARQ_DADOS', DADOS_DIR . '/escala.json');
define('ARQ_ADMIN', DADOS_DIR . '/admins.json');
define('ARQ_LOG', DADOS_DIR . '/auditoria.log');
define('ARQ_LIMITES', DADOS_DIR . '/limites.json');
define('DIR_BACKUP', DADOS_DIR . '/backups');
define('DIR_SESSOES', DADOS_DIR . '/sessoes');
define('SESSAO_OCIOSA', 30 * 60);
define('SESSAO_MAX', 8 * 3600);
define('MAX_CORPO', 64 * 1024);

/** Demonstração pública ativada explicitamente pela instalação. */
function demo_ativo(): bool
{
    return getenv('ESCALA_DEMO') === '1' || is_file(APP_DIR . '/demo.enabled');
}

final class Erro extends Exception
{
    public function __construct(string $msg, public int $status = 400, public array $extra = [])
    {
        parent::__construct($msg);
    }
}

// ============================================================ arquivos

function preparar_pasta(): void
{
    foreach ([DADOS_DIR, DIR_BACKUP, DIR_SESSOES] as $d) if (!is_dir($d)) mkdir($d, 0700, true);
    if (!is_file(DADOS_DIR . '/.htaccess')) file_put_contents(DADOS_DIR . '/.htaccess', "Require all denied\n");
    if (!is_file(ARQ_DADOS)) gravar_json(ARQ_DADOS, dados_iniciais());
    if (!is_file(ARQ_ADMIN)) gravar_json(ARQ_ADMIN, new stdClass());
}

function gravar_json(string $arq, $obj): void
{
    $tmp = $arq . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    $fh = fopen($tmp, 'xb');
    chmod($tmp, 0600);
    fwrite($fh, $json);
    fflush($fh);
    fclose($fh);
    rename($tmp, $arq);
}

function ler_json(string $arq): array
{
    return json_decode((string)file_get_contents($arq), true, 64, JSON_THROW_ON_ERROR) ?? [];
}

/** Executa $fn com trava exclusiva sobre os dados. */
function com_trava(callable $fn)
{
    $fh = fopen(DADOS_DIR . '/.trava', 'c');
    flock($fh, LOCK_EX);
    try { return $fn(); } finally { flock($fh, LOCK_UN); fclose($fh); }
}

function salvar_dados(array $dados): void
{
    copy(ARQ_DADOS, DIR_BACKUP . '/escala-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json');
    $bk = glob(DIR_BACKUP . '/escala-*.json') ?: [];
    sort($bk);
    foreach (array_slice($bk, 0, max(0, count($bk) - 200)) as $v) @unlink($v);
    $dados['config']['atualizado_em'] = date('Y-m-d\TH:i:s');
    gravar_json(ARQ_DADOS, $dados);
}

function auditar(string $usuario, string $acao, string $detalhe = ''): void
{
    $l = json_encode(['em' => date('Y-m-d\TH:i:s'), 'usuario' => $usuario, 'ip' => ip(), 'acao' => $acao,
                      'detalhe' => $detalhe], JSON_UNESCAPED_UNICODE) . "\n";
    $novo = !is_file(ARQ_LOG);
    file_put_contents(ARQ_LOG, $l, FILE_APPEND | LOCK_EX);
    if ($novo) chmod(ARQ_LOG, 0600);
}

function ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 64);
}

// ============================================================ senhas

function hash_senha(string $s): string
{
    return password_hash($s, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
}

function senha_forte(string $s): ?string
{
    if (mb_strlen($s) < 12) return 'A senha precisa ter pelo menos 12 caracteres.';
    $tipos = 0;
    foreach (['/[a-z]/', '/[A-Z]/', '/\d/', '/[^A-Za-z0-9]/'] as $p) $tipos += preg_match($p, $s);
    if ($tipos < 3) return 'Use pelo menos 3 tipos: minúsculas, maiúsculas, números e símbolos.';
    return null;
}

// ============================================================ limite de tentativas

/**
 * Bloqueio progressivo: após $livres falhas na janela, bloqueia $bloqueio s (dobrando a cada falha extra).
 * Retorna segundos de bloqueio restantes (0 = liberado).
 */
function limite(string $grupo, string $chave, string $op, int $livres = 5, int $janela = 900, int $bloqueio = 900): int
{
    $k = $grupo . ':' . hash('sha256', $chave);
    $fh = fopen(ARQ_LIMITES, 'c+');
    flock($fh, LOCK_EX);
    try {
        $raw = stream_get_contents($fh);
        $t = $raw ? (json_decode($raw, true) ?: []) : [];
        $agora = time();
        foreach ($t as $kk => $v) if (($v['ate'] ?? 0) < $agora && (end($v['f']) ?: 0) < $agora - 86400) unset($t[$kk]);
        $r = $t[$k] ?? ['f' => [], 'ate' => 0];
        $res = max(0, $r['ate'] - $agora);
        if ($op === 'falha') {
            $r['f'] = array_values(array_filter($r['f'], fn($x) => $agora - $x < $janela));
            $r['f'][] = $agora;
            if (count($r['f']) >= $livres) {
                $r['ate'] = $agora + min($bloqueio * 2 ** min(count($r['f']) - $livres, 10), 86400);
            }
            $t[$k] = $r;
        } elseif ($op === 'ok') {
            unset($t[$k]);
        }
        if ($op !== 'ver') {
            ftruncate($fh, 0); rewind($fh);
            fwrite($fh, json_encode($t));
        }
        return $res;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

// ============================================================ sessão admin

function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string)SESSAO_MAX);
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    session_save_path(DIR_SESSOES);
    session_name($https ? '__Host-gnescala' : 'gnescala');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function sessao_admin(bool $mutacao): array
{
    iniciar_sessao();
    $s = $_SESSION['adm'] ?? null;
    $agora = time();
    if (!$s || $agora - $s['uso'] > SESSAO_OCIOSA || $agora - $s['criada'] > SESSAO_MAX
        || ($s['versao'] ?? '') !== versao_admin($s['usuario'])) {
        $_SESSION = [];
        throw new Erro('Sessão expirada. Entre de novo.', 401);
    }
    if ($mutacao) {
        if (!mesma_origem() || !hash_equals($s['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
            throw new Erro('Requisição recusada.', 403);
        }
    }
    $_SESSION['adm']['uso'] = $agora;
    return $s;
}

/** Muda quando a senha muda: derruba as sessões antigas do usuário. */
function versao_admin(string $u): string
{
    $a = ler_json(ARQ_ADMIN);
    return isset($a[$u]) ? substr(hash('sha256', $a[$u]), 0, 16) : 'x';
}

function mesma_origem(): bool
{
    $origem = $_SERVER['HTTP_ORIGIN'] ?? null;
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($origem === null) return in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true);
    return preg_replace('#^https?://#', '', $origem) === $host;
}

// ============================================================ HTTP

function cabecalhos_seguranca(bool $html = false): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; "
        . "connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    if (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function responder_json(int $status, $obj): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($obj, JSON_UNESCAPED_UNICODE);
}

function corpo_json(): array
{
    if (!str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) throw new Erro('Envie JSON.', 415);
    $raw = file_get_contents('php://input', false, null, 0, MAX_CORPO + 1);
    if (strlen((string)$raw) > MAX_CORPO) throw new Erro('Requisição grande demais.', 413);
    $o = json_decode((string)$raw ?: '{}', true);
    if (!is_array($o)) throw new Erro('JSON inválido.');
    return $o;
}

function txt(array $c, string $k, int $max = 120, bool $obrig = true): string
{
    $v = $c[$k] ?? null;
    if ($v === null || $v === '') { if ($obrig) throw new Erro("Campo obrigatório: $k."); return ''; }
    if (!is_string($v) || mb_strlen($v) > $max || preg_match('/[\x00-\x1F\x7F]/', $v)) throw new Erro("Valor inválido em $k.");
    return trim($v);
}

function data_de(array $c, string $k, bool $obrig = true): ?int
{
    $v = txt($c, $k, 10, $obrig);
    if ($v === '') return null;
    try { $x = dn($v); } catch (InvalidArgumentException) { throw new Erro("Data inválida em $k."); }
    if ($x < dn('2020-01-01') || $x > dn('2040-12-31')) throw new Erro("Data fora do intervalo em $k.");
    return $x;
}

function so_digitos(string $v): string { return preg_replace('/\D/', '', $v); }
