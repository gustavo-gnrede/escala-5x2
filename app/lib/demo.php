<?php
declare(strict_types=1);
/* Calendário público fictício, independente dos dados de colaboradores. */

const CPF_DEMO = '00000000000';

function escala_demo(): array
{
    $ano = (int)date('Y') + ((int)date('n') >= 11 ? 1 : 0);
    $inicio = dn($ano . '-01-01');
    $fim = dn($ano . '-12-31');
    $feriasInicio = dn($ano . '-07-01');
    $feriasFim = dn($ano . '-07-30');
    $dias = '';
    for ($dia = $inicio; $dia <= $fim; $dia++) {
        $dias .= $dia >= $feriasInicio && $dia <= $feriasFim ? 'v'
            : (dsem($dia) === 6 ? 'd' : (dsem($dia) === 0 ? 'f' : 't'));
    }
    return [
        'nome' => 'ANA EXEMPLO',
        'inicio' => iso($inicio),
        'dias' => $dias,
        'feriados' => new stdClass(),
        'regras' => [[
            'desde' => iso($inicio), 'nome' => 'Demonstração 5x2', 'horas_dia' => 8.4,
            'horario' => ['entrada' => '08:00', 'almoco' => '12:00', 'retorno' => '14:00', 'saida' => '18:24'],
            'domingo_aberto' => false,
        ]],
        'atualizado_em' => date('Y-m-d\TH:i:s'),
    ];
}
