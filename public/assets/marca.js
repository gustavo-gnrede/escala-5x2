"use strict";
// Aplica a marca (nome, subtítulo, cor) definida no painel admin.
window.aplicarMarca = function (m) {
  if (!m) return;
  const raiz = document.documentElement.style;
  if (/^#[0-9a-f]{6}$/i.test(m.cor || "")) {
    const n = parseInt(m.cor.slice(1), 16);
    const mix = (c, alvo, t) => Math.round(c + (alvo - c) * t);
    const rgb = [n >> 16, (n >> 8) & 255, n & 255];
    const hex = a => "#" + a.map(v => v.toString(16).padStart(2, "0")).join("");
    raiz.setProperty("--laranja", m.cor);
    raiz.setProperty("--laranja-esc", hex(rgb.map(c => mix(c, 0, 0.28))));
    raiz.setProperty("--creme", hex(rgb.map(c => mix(c, 255, 0.88))));
    raiz.setProperty("--creme2", hex(rgb.map(c => mix(c, 255, 0.75))));
  }
  document.querySelectorAll(".js-empresa").forEach(e => { e.textContent = m.empresa || ""; });
  document.querySelectorAll(".js-subtitulo").forEach(e => { e.textContent = m.subtitulo || ""; });
  document.querySelectorAll(".js-logo").forEach(e => { e.alt = m.empresa || ""; });
  if (m.empresa) document.title = document.title.split(" · ")[0] + " · " + m.empresa;
};
(function () {
  const base = document.querySelector("script[src*='marca.js']").getAttribute("src").replace(/assets\/marca\.js(?:\?.*)?$/, "");
  fetch(base + "api.php?r=marca", { credentials: "same-origin" }).then(r => r.json()).then(window.aplicarMarca).catch(() => {});
})();
