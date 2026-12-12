<?php
declare(strict_types=1);
require (getenv('ESCALA_APP') ?: dirname(__DIR__) . '/app') . '/lib/app.php';
cabecalhos_seguranca();
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#FFFFFF">
<meta name="color-scheme" content="light">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Minha Escala">
<title>Minha Escala</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/estilo.css?v=<?= @filemtime(__DIR__ . "/assets/estilo.css") ?>">
<script src="assets/marca.js?v=<?= @filemtime(__DIR__ . "/assets/marca.js") ?>" defer></script>
<script src="assets/colaborador.js?v=<?= @filemtime(__DIR__ . "/assets/colaborador.js") ?>-demo2" defer></script>
</head>
<body>
<header class="barra">
  <div class="barra-in">
    <img src="api.php?r=logo" alt="" class="js-logo">
    <div class="marca"><b class="js-empresa"></b><span>Minha escala</span><span class="js-subtitulo" hidden></span></div>
    <button class="sair" id="sair" type="button" hidden>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
      Sair
    </button>
  </div>
</header>
<main>
  <section id="login" class="entra">
    <div class="icone-app" aria-hidden="true" style="--i:0">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg>
    </div>
    <h1 style="--i:1">Minha escala</h1>
    <p class="sub" style="--i:2">Digite seu CPF para ver os dias em que você trabalha e folga</p>
    <form id="form" autocomplete="off" style="--i:3" novalidate>
      <label for="cpf">CPF</label>
      <div class="campo-cpf" id="campo">
        <input id="cpf" class="grande" inputmode="numeric" enterkeyhint="go" autocomplete="off" autocorrect="off" autocapitalize="none" placeholder="000.000.000-00" maxlength="14" aria-describedby="dica erro" required>
        <span class="ok" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 17 19 7"/></svg></span>
      </div>
      <div class="progresso" aria-hidden="true"><i id="barraCpf"></i></div>
      <div class="dica" id="dica"><span id="dicaTxt">Só os números, o ponto e o traço entram sozinhos</span><span id="conta">0/11</span></div>
      <div class="erro" id="erro" role="alert" aria-live="assertive"></div>
      <div class="acoes">
        <button class="btn espera" id="entrar" type="submit">
          <span id="btnTxt">Ver minha escala</span>
          <svg class="seta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          <span class="gira" aria-hidden="true"></span>
        </button>
        <p class="nota">Só abre com o seu CPF. Dúvida ou troca de folga: fale com o RH</p>
      </div>
    </form>
    <?php if (demo_ativo()): ?>
    <div class="demo-box">
      <strong>Experimente uma escala fictícia</strong>
      <p>Ana Exemplo · CPF 000.000.000-00 · escala desde 16/12/2026, com férias agendadas.</p>
      <a id="usarDemo" class="demo-botao" href="?demo=1">Abrir demonstração</a>
    </div>
    <?php endif; ?>
  </section>

  <section id="painel" hidden>
    <div class="ola">
      <h1 id="nome"></h1>
      <p class="sub" id="periodo"></p>
    </div>
    <div class="destaques" id="destaques"></div>
    <div class="cartao">
      <div class="abas" role="tablist" id="abas"></div>
      <p class="resumo-mes" id="resumoMes"></p>
      <div class="cal" id="cal"></div>
      <div class="legenda">
        <span><i></i>Trabalho</span>
        <span><i class="c-f"></i>Folga</span>
        <span><i class="c-d"></i>Domingo</span>
        <span><i class="c-h"></i>Feriado</span>
        <span><i class="c-v"></i>Férias</span>
      </div>
      <div class="horario" id="horario"></div>
    </div>
  </section>
</main>
<footer id="rodape"></footer>
</body>
</html>
