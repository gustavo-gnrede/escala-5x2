<?php
declare(strict_types=1);
/*
 * Uso (no servidor, como o usuário dono do site):
 *   php cli.php usuario NOME            cria admin ou troca a senha (pede no terminal)
 *   php cli.php usuario NOME --gerar    cria com senha aleatória forte e mostra na tela
 *   php cli.php remover NOME
 *   php cli.php listar
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/lib/app.php';
preparar_pasta();
[$_, $cmd, $nome] = $argv + [null, null, null];
$admins = ler_json(ARQ_ADMIN);
function pedir(string $p): string { fwrite(STDOUT, $p); system('stty -echo'); $s = trim((string)fgets(STDIN)); system('stty echo'); fwrite(STDOUT, "\n"); return $s; }
switch ($cmd) {
    case 'usuario':
        $nome = strtolower((string)$nome);
        if (!preg_match('/^[a-z0-9._@-]{3,60}$/', $nome)) exit("Usuário: 3 a 40 caracteres (a-z 0-9 . _ - @).\n");
        if (in_array('--gerar', $argv, true)) {
            $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
            $s = ''; for ($i = 0; $i < 16; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)];
            $s = substr($s, 0, 8) . '-' . substr($s, 8) . '#' . random_int(10, 99);
        } else {
            $s = pedir("Nova senha para '$nome': ");
            if ($p = senha_forte($s)) exit("$p\n");
            if (pedir('Repita a senha: ') !== $s) exit("As senhas não conferem.\n");
        }
        $admins[$nome] = hash_senha($s);
        gravar_json(ARQ_ADMIN, $admins);
        auditar($nome, 'senha definida pelo terminal');
        echo "Admin '$nome' salvo." . (in_array('--gerar', $argv, true) ? " Senha: $s" : '') . "\n";
        break;
    case 'remover':
        unset($admins[strtolower((string)$nome)]);
        gravar_json($admins ? ARQ_ADMIN : ARQ_ADMIN, $admins ?: new stdClass());
        echo "Removido.\n";
        break;
    case 'listar':
        echo implode("\n", array_keys($admins)), "\n";
        break;
    default:
        echo "Uso: php cli.php usuario NOME [--gerar] | remover NOME | listar\n";
}
