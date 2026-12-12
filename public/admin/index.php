<?php
declare(strict_types=1);
require (getenv('ESCALA_APP') ?: dirname(__DIR__, 2) . '/app') . '/lib/app.php';
cabecalhos_seguranca();
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin da Escala</title>
<link rel="icon" href="../assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="../assets/admin-base.css?v=<?= @filemtime(__DIR__ . "/../assets/admin-base.css") ?>">
<link rel="stylesheet" href="../assets/admin.css?v=<?= @filemtime(__DIR__ . "/../assets/admin.css") ?>">
<script src="../assets/marca.js?v=<?= @filemtime(__DIR__ . "/../assets/marca.js") ?>" defer></script>
<script src="../assets/admin.js?v=<?= @filemtime(__DIR__ . "/../assets/admin.js") ?>" defer></script>
</head>
<body class="adm">
<header>
  <div class="topo largo">
    <img src="../api.php?r=logo" alt="" class="js-logo">
    <div class="marca"><b class="js-empresa"></b><span class="js-subtitulo"></span><br>Painel admin da escala</div>
  </div>
</header>

<main class="largo">
  <section id="login" class="cartao">
    <h1>Painel admin</h1>
    <p class="sub">Acesso restrito ao RH.</p>
    <form id="formLogin" autocomplete="on">
      <label for="usuario">Usuário</label>
      <input id="usuario" class="grande" autocomplete="username" required maxlength="60">
      <label for="senha" class="esp">Senha</label>
      <input id="senha" class="grande" type="password" autocomplete="current-password" required maxlength="200">
      <button class="btn" id="btnEntrar" type="submit">Entrar</button>
      <div class="erro" id="erroLogin" role="alert"></div>
    </form>
  </section>

  <section id="app" hidden>
    <nav class="menu" id="menu">
      <button data-aba="escala" aria-selected="true">Escala</button>
      <button data-aba="colab">Colaboradores</button>
      <button data-aba="ferias">Férias</button>
      <button data-aba="feriados">Feriados</button>
      <button data-aba="regras">Regras do gerador</button>
      <button data-aba="marca">Marca</button>
      <button data-aba="acessos">Acessos</button>
      <button data-aba="auditoria">Auditoria</button>
      <button data-aba="conta">Conta</button>
      <span class="quem" id="quem"></span>
    </nav>
    <div id="avisos" class="avisos" role="status"></div>
    <div id="avisoAtualizacao" class="aviso-atualizacao" role="status" hidden>
      <strong>Nova versão <span id="versaoNova"></span> disponível.</strong>
      <a href="https://github.com/gustavo-gnrede/escala-5x2/blob/main/README.md#atualizar" target="_blank" rel="noopener noreferrer">Ver como atualizar</a>
    </div>

    <!-- ESCALA -->
    <section data-painel="escala" class="cartao">
      <div class="barra">
        <button class="sec" id="mesAnt" type="button">‹</button>
        <h2 id="tituloMes"></h2>
        <button class="sec" id="mesProx" type="button">›</button>
        <span class="esp-auto"></span>
        <a class="pri botao" id="btnPdfMes" href="#">Baixar PDF do mês</a>
        <button class="sec" id="btnImprimir" type="button">Imprimir</button>
      </div>
      <p class="dica">Clique num dia para marcar ou tirar folga. <span class="pino">●</span> = folga marcada à mão (o gerador não mexe).
        O gerador mantém <b id="horizonte"></b> e refaz sozinho quando você muda férias, colaboradores, feriados ou regras.</p>
      <div class="rolagem"><table class="grade" id="grade"></table></div>
      <div class="legenda">
        <span><i></i>Trabalho</span><span><i class="c-f"></i>Folga</span><span><i class="c-d"></i>Domingo</span>
        <span><i class="c-h"></i>Feriado</span><span><i class="c-v"></i>Férias</span><span><i class="c-n"></i>Fora do quadro</span>
      </div>
      <h3>Baixar escala em PDF</h3>
      <form id="formPdf" class="linha">
        <label for="pdfDe" class="inline">De</label><select id="pdfDe" class="campo"></select>
        <label for="pdfAte" class="inline">até</label><select id="pdfAte" class="campo"></select>
        <select id="pdfFunc" class="campo" aria-label="Colaborador"></select>
        <button class="pri" type="submit">Baixar PDF</button>
      </form>
      <p class="dica">Uma página por mês, em A4 deitado, com o timbrado, legenda, feriados, férias e campos de assinatura.</p>
      <div class="dupla">
        <div>
          <h3>Verificação das regras</h3>
          <ul id="problemas" class="lista-prob"></ul>
        </div>
        <div>
          <h3>Refazer a escala</h3>
          <p class="dica">Refaz as folgas automáticas a partir da data (nunca mexe no passado nem nas folgas marcadas à mão).</p>
          <form id="formRegerar" class="linha">
            <input type="date" id="regerarDe" class="campo" required>
            <button class="pri" type="submit">Refazer</button>
          </form>
          <form id="formHorizonte" class="linha">
            <label for="mesesFrente" class="inline">Manter gerado</label>
            <select id="mesesFrente" class="campo"></select>
            <button class="sec" type="submit">Salvar</button>
          </form>
        </div>
      </div>
    </section>

    <!-- COLABORADORES -->
    <section data-painel="colab" class="cartao" hidden>
      <h2>Colaboradores</h2>
      <table class="tab" id="tabColab"></table>
      <h3 id="tituloFormColab">Incluir colaborador</h3>
      <form id="formColab" class="form-grade">
        <input type="hidden" id="colabId">
        <div><label for="colabNome">Nome completo</label><input id="colabNome" class="campo" required maxlength="80"></div>
        <div><label for="colabCpf">CPF</label><input id="colabCpf" class="campo" required maxlength="14" inputmode="numeric" placeholder="000.000.000-00"></div>
        <div><label for="colabSexo">Sexo</label><select id="colabSexo" class="campo"><option>Feminino</option><option>Masculino</option><option>Outro</option></select></div>
        <div><label for="colabAdm">Admissão (1º dia de trabalho)</label><input id="colabAdm" class="campo" type="date"></div>
        <div class="acoes"><button class="pri" type="submit">Salvar</button><button class="sec" type="button" id="colabCancelar" hidden>Cancelar edição</button></div>
      </form>
    </section>

    <!-- FÉRIAS -->
    <section data-painel="ferias" class="cartao" hidden>
      <h2>Férias</h2>
      <table class="tab" id="tabFerias"></table>
      <h3>Lançar férias</h3>
      <form id="formFerias" class="form-grade">
        <div><label for="feriasFunc">Colaborador</label><select id="feriasFunc" class="campo" required></select></div>
        <div><label for="feriasIni">Início</label><input id="feriasIni" class="campo" type="date" required></div>
        <div><label for="feriasDias">Dias corridos</label><input id="feriasDias" class="campo" type="number" min="1" max="30" value="30" required></div>
        <div><label for="feriasFim">Fim</label><input id="feriasFim" class="campo" type="date" required></div>
        <div class="acoes"><button class="pri" type="submit">Lançar férias</button></div>
      </form>
    </section>

    <!-- FERIADOS -->
    <section data-painel="feriados" class="cartao" hidden>
      <h2>Feriados</h2>
      <p class="dica">Cadastre os feriados nacionais, estaduais e municipais aplicáveis à sua equipe. Inclua pontos facultativos apenas se a empresa for fechar.</p>
      <label class="check"><input type="checkbox" id="sextaSanta"> Sexta-feira Santa (data móvel, calculada todo ano)</label>
      <div class="barra"><button class="sec" id="anoAnt" type="button">‹</button><h3 id="tituloAno"></h3><button class="sec" id="anoProx" type="button">›</button></div>
      <table class="tab" id="tabFeriados"></table>
      <h3>Incluir feriado</h3>
      <form id="formFeriado" class="form-grade">
        <div><label for="ferData">Data</label><input id="ferData" class="campo" type="date" required></div>
        <div class="largo2"><label for="ferNome">Nome</label><input id="ferNome" class="campo" required maxlength="80"></div>
        <div><label class="check"><input type="checkbox" id="ferAnual"> Repete todo ano</label></div>
        <div class="acoes"><button class="pri" type="submit">Incluir</button></div>
      </form>
    </section>

    <!-- REGRAS -->
    <section data-painel="regras" class="cartao" hidden>
      <h2>Regras do gerador</h2>
      <p class="dica">Cada regra vale a partir de uma data. Mudar a regra refaz a escala dali em diante, sem alterar o passado.</p>
      <table class="tab" id="tabRegras"></table>
      <h3 id="tituloRegra">Nova regra</h3>
      <form id="formRegra">
        <div class="form-grade">
          <div><label for="rgDesde">Vale a partir de</label><input id="rgDesde" class="campo" type="date" required></div>
          <div class="largo2"><label for="rgNome">Nome da regra</label><input id="rgNome" class="campo" required maxlength="60"></div>
        </div>
        <fieldset><legend>Folgas</legend>
          <div class="form-grade">
            <div><label for="rgFolgas">Dias de descanso por semana</label><select id="rgFolgas" class="campo"><option value="1">1 (6x1)</option><option value="2">2 (5x2)</option><option value="3">3 (4x3)</option></select></div>
            <div><label for="rgSeguidos">Máx. de dias de descanso seguidos</label><select id="rgSeguidos" class="campo"><option value="1">1 — folgas nunca juntas</option><option value="2">2 — permite 2 folgas juntas</option><option value="3">3</option><option value="4">4</option></select></div>
            <div><label for="rgMesmoDia">Máx. de pessoas de folga no mesmo dia</label><input id="rgMesmoDia" class="campo" type="number" min="1" max="50"></div>
            <div><label for="rgMinServ">Mínimo de pessoas trabalhando por dia</label><input id="rgMinServ" class="campo" type="number" min="0" max="50"></div>
          </div>
          <label class="check"><input type="checkbox" id="rgFeriado"> Permitir folga cair em feriado (desmarcado = o gerador pula os feriados)</label>
        </fieldset>
        <fieldset><legend>Domingos</legend>
          <label class="check"><input type="checkbox" id="rgDomAberto"> Empresa abre aos domingos (o domingo entra no rodízio de folgas)</label>
          <div id="boxDomingos">
            <p class="dica">Domingos de folga por mês, por sexo. Domingo que cai em feriado conta como folga.</p>
            <table class="tab estreita">
              <tr><th></th><th>Mínimo por mês</th><th>Máximo por mês</th></tr>
              <tr><td>Feminino</td><td><input id="rgMinF" class="campo" type="number" min="0" max="5"></td><td><input id="rgMaxF" class="campo" type="number" min="0" max="5"></td></tr>
              <tr><td>Masculino</td><td><input id="rgMinM" class="campo" type="number" min="0" max="5"></td><td><input id="rgMaxM" class="campo" type="number" min="0" max="5"></td></tr>
              <tr><td>Outro</td><td><input id="rgMinO" class="campo" type="number" min="0" max="5"></td><td><input id="rgMaxO" class="campo" type="number" min="0" max="5"></td></tr>
            </table>
          </div>
        </fieldset>
        <fieldset><legend>Horário</legend>
          <div class="form-grade">
            <div><label for="rgEnt">Entrada</label><input id="rgEnt" class="campo" type="time"></div>
            <div><label for="rgAlm">Almoço</label><input id="rgAlm" class="campo" type="time"></div>
            <div><label for="rgRet">Retorno</label><input id="rgRet" class="campo" type="time"></div>
            <div><label for="rgSai">Saída</label><input id="rgSai" class="campo" type="time"></div>
            <div><label for="rgHoras">Horas por dia</label><input id="rgHoras" class="campo" type="number" step="0.01" min="0" max="12"></div>
          </div>
        </fieldset>
        <div class="acoes"><button class="pri" type="submit">Salvar regra e refazer escala</button><button class="sec" type="button" id="rgNova">Nova regra</button></div>
      </form>
    </section>

    <!-- MARCA -->
    <section data-painel="marca" class="cartao" hidden>
      <h2>Marca</h2>
      <form id="formMarca" class="form-grade">
        <div><label for="mkEmpresa">Nome da empresa</label><input id="mkEmpresa" class="campo" required maxlength="60"></div>
        <div class="largo2"><label for="mkSub">Subtítulo</label><input id="mkSub" class="campo" maxlength="100"></div>
        <div><label for="mkCor">Cor principal</label><input id="mkCor" class="campo cor" type="color"></div>
        <div class="acoes"><button class="pri" type="submit">Salvar marca</button></div>
      </form>
      <h3>Logo</h3>
      <div class="logo-box"><img src="../api.php?r=logo" alt="Logo atual" id="logoAtual"></div>
      <form id="formLogo" class="linha">
        <input type="file" id="mkLogo" accept="image/png,image/jpeg,image/webp" required>
        <button class="pri" type="submit">Enviar logo</button>
      </form>
      <p class="dica">PNG, JPG ou WEBP, até 1 MB.</p>
    </section>

    <!-- ACESSOS -->
    <section data-painel="acessos" class="cartao" hidden>
      <h2>Acessos dos colaboradores</h2>
      <p class="dica">Cada vez que alguém abre a escala pelo CPF fica registrado aqui. Tentativas com CPF que não está na escala aparecem só com o final do número.</p>
      <h3>Resumo por colaborador</h3>
      <table class="tab" id="tabAcessosResumo"></table>
      <h3>Histórico</h3>
      <div class="linha">
        <select id="filtroAcesso" class="campo" aria-label="Filtrar"></select>
        <button class="sec" id="btnAtualizarAcessos" type="button">Atualizar</button>
      </div>
      <table class="tab" id="tabAcessos"></table>
    </section>

    <!-- AUDITORIA -->
    <section data-painel="auditoria" class="cartao" hidden>
      <h2>Auditoria</h2>
      <p class="dica">Tudo o que foi feito no painel, com usuário, IP e horário (últimos 400 registros).</p>
      <table class="tab" id="tabAudit"></table>
    </section>

    <!-- CONTA -->
    <section data-painel="conta" class="cartao" hidden>
      <h2>Conta</h2>
      <h3>Atualizações</h3>
      <p>Versão instalada: <strong id="versaoInstalada">—</strong></p>
      <p id="estadoAtualizacao" class="dica" role="status">Aguardando verificação.</p>
      <button class="sec" id="btnVerificarAtualizacao" type="button">Verificar agora</button>
      <h3>Trocar senha</h3>
      <form id="formSenha" class="form-grade">
        <div><label for="sAtual">Senha atual</label><input id="sAtual" class="campo" type="password" autocomplete="current-password" required></div>
        <div><label for="sNova">Nova senha</label><input id="sNova" class="campo" type="password" autocomplete="new-password" required minlength="12"></div>
        <div><label for="sNova2">Repita a nova</label><input id="sNova2" class="campo" type="password" autocomplete="new-password" required minlength="12"></div>
        <div class="acoes"><button class="pri" type="submit">Trocar senha</button></div>
      </form>
      <p class="dica">Mínimo de 12 caracteres, com 3 tipos entre minúsculas, maiúsculas, números e símbolos. Ao trocar, todas as sessões abertas são encerradas.</p>
      <h3>Backup</h3>
      <p><a class="sec botao" href="../api.php?r=exportar">Baixar backup dos dados (JSON)</a></p>
      <p class="dica">O servidor também guarda uma cópia automática antes de cada alteração (últimas 200).</p>
      <h3>Sessão</h3>
      <button class="sec" id="btnSair" type="button">Sair</button>
    </section>
  </section>

  <!-- impressão -->
  <section id="impressao" class="so-impressao"></section>
</main>

<div id="menuDia" class="menu-dia" hidden role="menu"></div>
<div id="modal" class="modal" hidden>
  <div class="modal-caixa" role="dialog" aria-modal="true">
    <h3 id="modalTitulo"></h3>
    <div id="modalCorpo"></div>
    <div class="acoes"><button class="sec" id="modalNao" type="button">Cancelar</button><button class="pri" id="modalSim" type="button">Confirmar</button></div>
  </div>
</div>
</body>
</html>
