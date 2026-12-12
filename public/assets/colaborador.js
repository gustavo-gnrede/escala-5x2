"use strict";
const ROTULO = { t: "Trabalho", f: "Folga", d: "Domingo", h: "Feriado", v: "Férias", n: "" };
const MESES = ["Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho", "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro"];
const SEM = ["Dom", "Seg", "Ter", "Qua", "Qui", "Sex", "Sáb"];
const SEM_LONGO = ["domingo", "segunda", "terça", "quarta", "quinta", "sexta", "sábado"];
const $ = id => document.getElementById(id);
const el = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; };
const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
const fmt = d => `${SEM_LONGO[d.getDay()]}, ${String(d.getDate()).padStart(2, "0")}/${String(d.getMonth() + 1).padStart(2, "0")}`;
const brData = s => s.split("-").reverse().join("/");
const hm = h => { const m = Math.round(h * 60); return `${Math.floor(m / 60)}h${String(m % 60).padStart(2, "0")}`; };

function cpfValido(c) {
  if ($("usarDemo") && c === "00000000000") return true;
  if (!/^\d{11}$/.test(c) || /^(\d)\1{10}$/.test(c)) return false;
  for (const t of [9, 10]) {
    let s = 0; for (let i = 0; i < t; i++) s += +c[i] * (t + 1 - i);
    if (((s * 10) % 11) % 10 !== +c[t]) return false;
  }
  return true;
}

const cpfInput = $("cpf");
const campo = $("campo"), btn = $("entrar"), btnTxt = $("btnTxt");
const reduz = matchMedia("(prefers-reduced-motion: reduce)");

function atualizaCampo() {
  const d = cpfInput.value.replace(/\D/g, "").slice(0, 11);
  const ok = d.length === 11 && cpfValido(d);
  $("barraCpf").style.setProperty("--p", d.length / 11);
  $("conta").textContent = `${d.length}/11`;
  campo.classList.toggle("valido", ok);
  btn.classList.toggle("espera", !ok);
  btn.classList.toggle("pronto", ok);
  $("dicaTxt").textContent = d === "00000000000" && ok ? "CPF fictício de demonstração"
    : d.length === 11 && !ok ? "Esse CPF não confere, revise os números"
    : ok ? "CPF completo, pode tocar em Ver minha escala" : "Só os números, o ponto e o traço entram sozinhos";
  return { d, ok };
}

cpfInput.addEventListener("input", () => {
  const d = cpfInput.value.replace(/\D/g, "").slice(0, 11);
  cpfInput.value = d.replace(/(\d{3})(\d)/, "$1.$2").replace(/(\d{3})\.(\d{3})(\d)/, "$1.$2.$3").replace(/(\d{3})\.(\d{3})\.(\d{3})(\d)/, "$1.$2.$3-$4");
  if ($("erro").textContent) $("erro").textContent = "";
  atualizaCampo();
});

function erro(msg) {
  $("erro").textContent = msg;
  campo.classList.remove("balanca"); void campo.offsetWidth; campo.classList.add("balanca");
  if (navigator.vibrate) navigator.vibrate(40);
  cpfInput.focus();
}
campo.addEventListener("animationend", () => campo.classList.remove("balanca"));

// Troca de tela com direção: "vai" (login → escala) e "volta" (escala → login).
function trocaTela(direcao, mudar) {
  const raiz = document.documentElement;
  if (document.startViewTransition && !reduz.matches) {
    raiz.classList.add(direcao);
    const t = document.startViewTransition(mudar);
    t.finished.finally(() => raiz.classList.remove(direcao));
    return;
  }
  mudar();
  if (reduz.matches) return;
  const alvo = direcao === "vai" ? $("painel") : $("login");
  alvo.classList.remove("tela-dir", "tela-esq"); void alvo.offsetWidth;
  alvo.classList.add(direcao === "vai" ? "tela-dir" : "tela-esq");
}

$("form").addEventListener("submit", async ev => {
  ev.preventDefault();
  const { d: cpf, ok } = atualizaCampo();
  $("erro").textContent = "";
  if (cpf.length < 11) { erro(`Faltam ${11 - cpf.length} números do CPF`); return; }
  if (!ok) { erro("CPF inválido. Confira os números"); return; }
  btn.disabled = true; btn.classList.add("carregando"); btnTxt.textContent = "Abrindo sua escala";
  try {
    const r = await fetch("api.php?r=minha-escala", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ cpf }) });
    const j = await r.json();
    if (!r.ok) { erro(j.erro || "Não foi possível abrir a escala"); return; }
    cpfInput.value = ""; atualizaCampo();
    mostrar(j);
  } catch (e) {
    erro("Sem conexão com o servidor. Tente de novo");
  } finally {
    btn.disabled = false; btn.classList.remove("carregando"); btnTxt.textContent = "Ver minha escala";
  }
});

$("sair").addEventListener("click", () => {
  trocaTela("volta", () => {
    $("painel").hidden = true; $("login").hidden = false; $("sair").hidden = true;
    $("login").classList.remove("entra");
    for (const id of ["cal", "destaques", "abas", "horario"]) $(id).replaceChildren();
    $("rodape").textContent = "";
    window.scrollTo(0, 0);
  });
  setTimeout(() => cpfInput.focus({ preventScroll: true }), 340);
});

function regraEm(regras, data) {
  let r = regras[0];
  for (const x of regras) if (x.desde <= data) r = x;
  return r;
}

function mostrar(p) {
  trocaTela("vai", () => montar(p));
}

if ($("usarDemo") && new URLSearchParams(location.search).get("demo") === "1") {
  fetch("api.php?r=demo", { credentials: "same-origin" })
    .then(async r => { const j = await r.json(); if (!r.ok) throw new Error(j.erro || "Não foi possível abrir a demonstração"); return j; })
    .then(mostrar)
    .catch(e => erro(e.message));
}

function montar(p) {
  $("login").hidden = true; $("painel").hidden = false; $("sair").hidden = false; window.scrollTo(0, 0);
  const [y, m, d] = p.inicio.split("-").map(Number);
  const dias = [...p.dias].map((c, i) => ({ data: new Date(y, m - 1, d + i), c }));
  $("nome").textContent = `Olá, ${p.nome.split(" ")[0]}`;
  const ult = dias[dias.length - 1].data;
  $("periodo").textContent = `Escala de ${MESES[m - 1].toLowerCase()}/${y} a ${MESES[ult.getMonth()].toLowerCase()}/${ult.getFullYear()}`;
  $("rodape").textContent = p.atualizado_em ? `Escala atualizada em ${brData(p.atualizado_em.slice(0, 10))}` : "";

  const hoje = new Date(); hoje.setHours(0, 0, 0, 0);
  const futuros = dias.filter(x => x.data >= hoje);
  const proxTrab = futuros.find(x => x.data > hoje && x.c === "t");
  const proxFolga = futuros.find(x => x.c === "f");
  const ferias = futuros.length ? dias.filter(x => x.c === "v" && x.data >= hoje) : [];
  const cards = [];
  const hojeItem = dias.find(x => iso(x.data) === iso(hoje));
  if (hojeItem && hojeItem.c !== "n") cards.push(["Hoje", ROTULO[hojeItem.c], fmt(hojeItem.data)]);
  if (proxTrab) {
    const h = regraEm(p.regras, iso(proxTrab.data)).horario || {};
    cards.push(["Próximo dia de trabalho", fmt(proxTrab.data), h.entrada ? `${h.entrada} às ${h.saida}` : ""]);
  }
  if (proxFolga) cards.push(["Próxima folga", fmt(proxFolga.data), ""]);
  if (ferias.length) cards.push(["Férias", `${fmt(ferias[0].data)} a ${fmt(ferias[ferias.length - 1].data)}`, `${ferias.length} dias`]);
  $("destaques").replaceChildren(...cards.map(([r, v, det], i) => {
    const c = el("div", "dest"); c.style.setProperty("--i", i);
    c.append(el("div", "rot", r), el("div", "val", v), el("div", "det", det)); return c;
  }));
  const painel = $("painel");
  painel.classList.remove("cascata"); void painel.offsetWidth; painel.classList.add("cascata");
  [...painel.children].forEach((x, i) => x.style.setProperty("--i", i));

  const meses = [...new Set(dias.map(x => `${x.data.getFullYear()}-${x.data.getMonth()}`))];
  let atual = meses.find(k => k === `${hoje.getFullYear()}-${hoje.getMonth()}`) || meses[0];
  const abas = $("abas");

  const render = () => {
    [...abas.children].forEach(b => { const sel = b.dataset.k === atual; b.setAttribute("aria-selected", sel); if (sel) b.scrollIntoView({ block: "nearest", inline: "nearest" }); });
    const [ay, am] = atual.split("-").map(Number);
    const doMes = dias.filter(x => x.data.getFullYear() === ay && x.data.getMonth() === am);
    let horas = 0;
    for (const x of doMes) if (x.c === "t") horas += regraEm(p.regras, iso(x.data)).horas_dia || 0;
    const trab = doMes.filter(x => x.c === "t").length;
    const folgas = doMes.filter(x => x.c === "f").length;
    let txt = `${trab} dias de trabalho · ${folgas} folgas`;
    if (horas) txt += ` · ${hm(horas)} de trabalho`;
    $("resumoMes").textContent = txt;
    const cal = $("cal"); cal.replaceChildren();
    for (const s of SEM) cal.append(el("div", "sem", s));
    for (let i = 0; i < new Date(ay, am, 1).getDay(); i++) cal.append(el("div", "dia vazio"));
    const ultimo = new Date(ay, am + 1, 0).getDate();
    for (let dd = 1; dd <= ultimo; dd++) {
      const data = new Date(ay, am, dd);
      const item = doMes.find(x => x.data.getDate() === dd);
      const c = item ? item.c : "n";
      const fer = p.feriados[iso(data)];
      const cel = el("div", `dia ${c}${iso(data) === iso(hoje) ? " hoje" : ""}`);
      const domingo = data.getDay() === 0;
      cel.title = c === "f" ? ["Folga", domingo ? "domingo" : null, fer ? `feriado: ${fer}` : null].filter(Boolean).join(" · ")
        : fer ? `Feriado: ${fer}` : ROTULO[c];
      const rot = (c === "t" || c === "d") ? "" : (c === "f" ? "Folga" : ROTULO[c]);
      cel.append(el("span", "n", dd), el("span", "s", rot));
      cal.append(cel);
    }
    const r = regraEm(p.regras, iso(new Date(ay, am + 1, 0)));
    const box = $("horario"); box.replaceChildren();
    if (r.horario && r.horario.entrada) {
      box.append(el("b", null, `Horário (${r.nome})`));
      const t = el("table");
      const h = el("tr"); for (const x of ["Entrada", "Almoço", "Retorno", "Saída", "Total"]) h.append(el("th", null, x));
      const b = el("tr"); for (const x of [r.horario.entrada, r.horario.almoco, r.horario.retorno, r.horario.saida, r.horas_dia ? hm(r.horas_dia) : ""]) b.append(el("td", null, x));
      t.append(h, b); box.append(t);
    }
    const antes = p.regras.filter(x => x.desde > iso(new Date(ay, am, 1)) && x.desde <= iso(new Date(ay, am + 1, 0)));
    for (const x of antes) box.append(el("div", "obs", `A partir de ${brData(x.desde)} vale: ${x.nome}.`));
  };
  abas.replaceChildren(...meses.map(k => {
    const [ay, am] = k.split("-").map(Number);
    const b = el("button", "aba", `${MESES[am]} ${ay}`);
    b.type = "button"; b.setAttribute("role", "tab"); b.dataset.k = k;
    b.onclick = () => {
      if (k === atual) return;
      const dir = meses.indexOf(k) > meses.indexOf(atual) ? "prox" : "ant";
      atual = k; render();
      const cal = $("cal"); cal.classList.remove("prox", "ant"); void cal.offsetWidth; cal.classList.add(dir);
    };
    return b;
  }));
  render();
}
