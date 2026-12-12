<?php
declare(strict_types=1);
/* Colaborador fictício calculado pelo mesmo Calendario usado no portal. */

const CPF_DEMO = '00000000000';

function escala_demo(): array
{
    $ano = (int)date('Y') + ((int)date('n') >= 11 ? 1 : 0);
    $inicio = dn($ano . '-01-01');
    $fim = dn($ano . '-12-31');
    $feriasInicio = dn($ano . '-07-05');
    $feriasFim = dn($ano . '-08-03');

    // Trabalha no primeiro e no terceiro domingo disponível de cada mês.
    // Durante as férias, julho ainda tem um domingo de trabalho antes do início.
    $domingosTrabalho = [];
    for ($y = $ano - 1; $y <= $ano + 1; $y++) {
        for ($m = 1; $m <= 12; $m++) {
            $disponiveis = [];
            $ultimo = (int)gmdate('t', gmmktime(0, 0, 0, $m, 1, $y));
            for ($dia = 1; $dia <= $ultimo; $dia++) {
                $x = dn(sprintf('%04d-%02d-%02d', $y, $m, $dia));
                if (dsem($x) === 6 && ($x < $feriasInicio || $x > $feriasFim)) $disponiveis[] = iso($x);
            }
            foreach ([0, 2] as $i) if (isset($disponiveis[$i])) $domingosTrabalho[$disponiveis[$i]] = true;
        }
    }

    $folgas = [];
    for ($x = $inicio; $x <= $fim; $x++) {
        if ($x >= $feriasInicio && $x <= $feriasFim) continue;
        $trabalhaDomingo = isset($domingosTrabalho[iso(segunda($x) + 6)]);
        $semana = dsem($x);
        if (($trabalhaDomingo && in_array($semana, [0, 3], true)) ||
            (!$trabalhaDomingo && in_array($semana, [2, 6], true))) {
            $folgas[iso($x)] = 'm';
        }
    }

    $regra = REGRA_PADRAO;
    $regra['desde'] = iso($inicio);
    $regra['nome'] = 'Demonstração 5x2';
    $regra['domingo_aberto'] = true;
    $dados = [
        'config' => ['inicio' => iso($inicio), 'gerado_ate' => iso($fim),
                     'atualizado_em' => date('Y-m-d\TH:i:s')],
        'regras' => [$regra],
        'funcionarios' => [[
            'id' => 'demo', 'nome' => 'ANA EXEMPLO', 'cpf' => CPF_DEMO,
            'sexo' => 'Outro', 'admissao' => iso($inicio), 'desligamento' => null,
        ]],
        'ferias' => [['id' => 'demo-ferias', 'func' => 'demo',
                      'inicio' => iso($feriasInicio), 'fim' => iso($feriasFim)]],
        'folgas' => ['demo' => $folgas],
        'bloqueios' => [],
        'feriados' => ['fixos' => [], 'sexta_santa' => false, 'extras' => [], 'removidos' => []],
    ];
    $escala = escala_colaborador($dados, CPF_DEMO);
    unset($escala['_func']);
    return $escala;
}
