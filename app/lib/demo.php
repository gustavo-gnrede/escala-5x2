<?php
declare(strict_types=1);
/* Colaborador fictício calculado pelo mesmo Calendario usado no portal. */

const CPF_DEMO = '00000000000';

function escala_demo(): array
{
    $ano = 2027;
    $inicio = dn('2026-12-16');
    $fim = dn($ano . '-12-31');
    $feriasInicio = dn($ano . '-07-05');
    $feriasFim = dn($ano . '-08-03');

    // Trabalha no primeiro e no terceiro domingo disponível de cada mês.
    // Durante as férias, julho ainda tem um domingo de trabalho antes do início.
    $domingosTrabalho = [];
    for ($y = 2026; $y <= $ano + 1; $y++) {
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
    $regra['nome'] = 'Demonstração 5x2 · 42h';
    $regra['domingo_aberto'] = true;
    $regra['horas_dia'] = 8.4;
    $regra['horario'] = ['entrada' => '08:00', 'almoco' => '12:00',
                          'retorno' => '14:00', 'saida' => '18:24'];
    $regra40 = $regra;
    $regra40['desde'] = iso(segunda(dn('2027-12-16')));
    $regra40['nome'] = 'Demonstração 5x2 · 40h';
    $regra40['horas_dia'] = 8.0;
    $regra40['horario']['saida'] = '18:00';
    $dados = [
        'config' => ['inicio' => iso($inicio), 'gerado_ate' => iso($fim),
                     'atualizado_em' => date('Y-m-d\TH:i:s')],
        'regras' => [$regra, $regra40],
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
