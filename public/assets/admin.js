"use strict";
/* Painel admin da escala. Todo texto vindo do servidor entra via textContent. */

const API = "../api.php";
const MESES = ["Janeiro", "Fevereiro", "Março", "Abril", "Maio", "Junho", "Julho", "Agosto", "Setembro", "Outubro", "Novembro", "Dezembro"];
const SEMC = ["seg", "ter", "qua", "qui", "sex", "sáb", "dom"];
const ROT = { t: "Trabalho", f: "Folga", d: "Domingo", h: "Feriado", v: "Férias", n: "Fora do quadro" };
const LETRA = { t: "", f: "F", d: "D", h: "FER", v: "FÉR", n: "" };
const $ = id => document.getElementById(id);

let S = null;          // estado vindo do servidor
let csrf = "";
let mesVisto = null;   // {a, m}
let anoFer = null;

// ---------------------------------------------------------------- utilidades
function h(tag, attrs, ...filhos) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v == null || v === false) continue;
    if (k === "class") e.className = v;
    else if (k.startsWith("on")) e.addEventListener(k.slice(2), v);
    else if (k === "dataset") Object.assign(e.dataset, v);
    else e.setAttribute(k, v === true ? "" : v);
  }
  for (const f of filhos.flat()) if (f != null && f !== false) e.append(f instanceof Node ? f : String(f));
  return e;
}
const dnum = s => Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5;
const isoN = n => new Date(n * 864e5).toISOString().slice(0, 10);
const br = s => s ? s.slice(8, 10) + "/" + s.slice(5, 7) + "/" + s.slice(0, 4) : "";
const brc = s => s.slice(8, 10) + "/" + s.slice(5, 7);
const dsem = n => (n + 3) % 7;          // 0 = segunda
const hm = x => { const m = Math.round(x * 60); return `${Math.floor(m / 60)}h${String(m % 60).padStart(2, "0")}`; };
const primeiro = n => n.split(" ")[0].charAt(0) + n.split(" ")[0].slice(1).toLowerCase();
const cpfFmt = c => c.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, "$1.$2.$3-$4");
const fimMes = (a, m) => new Date(Date.UTC(a, m + 1, 0)).toISOString().slice(0, 10);
function regraEm(data) { let r = S.regras[0]; for (const x of S.regras) if (x.desde <= data) r = x; return r; }
function codigo(f, data) {
  const i = dnum(data) - dnum(S.config.inicio);
  return i >= 0 && i < f.dias.length ? f.dias[i] : "n";
}

// ---------------------------------------------------------------- mensagens
function aviso(tipo, texto) {
  const a = h("div", { class: "aviso " + tipo }, h("span", {}, texto), h("button", { type: "button", "aria-label": "Fechar", onclick: e => e.currentTarget.parentElement.remove() }, "×"));
  $("avisos").append(a);
  if (tipo === "ok") setTimeout(() => a.remove(), 6000);
}
function limparAvisos() { $("avisos").replaceChildren(); }

function modal(titulo, corpo, textoSim = "Confirmar") {
  return new Promise(res => {
    $("modalTitulo").textContent = titulo;
    $("modalCorpo").replaceChildren(...[].concat(corpo));
    $("modalSim").textContent = textoSim;
    $("modal").hidden = false;
    const fim = v => { $("modal").hidden = true; $("modalSim").onclick = $("modalNao").onclick = null; res(v); };
    $("modalSim").onclick = () => fim(true);
    $("modalNao").onclick = () => fim(false);
    const primeiroCampo = $("modalCorpo").querySelector("input");
    (primeiroCampo || $("modalSim")).focus();
  });
}

// ---------------------------------------------------------------- servidor
async function chamar(rota, corpo, extraQs = "") {
  const op = { credentials: "same-origin", headers: {} };
  if (corpo !== undefined) {
    op.method = "POST";
    op.headers["Content-Type"] = "application/json";
    op.headers["X-CSRF"] = csrf;
    op.body = JSON.stringify(corpo);
  }
  let r;
  try { r = await fetch(`${API}?r=${rota}${extraQs}`, op); }
  catch (e) { throw { status: 0, erro: "Sem conexão com o servidor." }; }
  let j = {};
  try { j = await r.json(); } catch (e) { /* vazio */ }
  if (r.status === 401 && rota !== "entrar") { mostrarLogin(S ? "Sua sessão expirou. Entre de novo." : ""); throw { status: 401, erro: j.erro }; }
  if (!r.ok) throw { status: r.status, ...j };
  return j;
}

async function acao(tipo, corpo, msgOk) {
  try {
    const j = await chamar("acao", corpo, "&tipo=" + encodeURIComponent(tipo));
    receber(j);
    if (msgOk) aviso("ok", msgOk);
    for (const a of j.avisos || []) aviso("alerta", a);
    return j;
  } catch (e) {
    if (e.status === 409 && e.forcavel) {
      if (await modal("Confirmar mesmo assim?", h("p", {}, e.erro), "Fazer mesmo assim")) return acao(tipo, { ...corpo, forcar: true }, msgOk);
      return null;
    }
    if (e.status !== 401) aviso("falha", e.erro || "Erro ao salvar.");
    return null;
  }
}

function receber(j) {
  S = j;
  csrf = j.csrf;
  $("quem").textContent = "Conectado: " + j.usuario;
  if (!mesVisto) { const d = new Date(); mesVisto = { a: d.getFullYear(), m: d.getMonth() }; }
  if (!anoFer) anoFer = new Date().getFullYear();
  renderTudo();
}

// ---------------------------------------------------------------- login
function mostrarLogin(msg) {
  $("app").hidden = true; $("login").hidden = false;
  $("avisoAtualizacao").hidden = true;
  $("erroLogin").textContent = msg || "";
  S = null;
}

async function verificarAtualizacao() {
  const botao = $("btnVerificarAtualizacao");
  botao.disabled = true;
  $("estadoAtualizacao").textContent = "Verificando a versão publicada…";
  try {
    const info = await chamar("atualizacao");
    $("versaoInstalada").textContent = info.instalada;
    $("avisoAtualizacao").hidden = !info.nova;
    if (info.nova) {
      $("versaoNova").textContent = info.publicada;
      $("estadoAtualizacao").textContent = `Nova versão ${info.publicada} disponível. Consulte as instruções antes de atualizar.`;
    } else if (info.publicada === null) {
      $("estadoAtualizacao").textContent = "Não foi possível consultar a versão publicada. Tente novamente mais tarde.";
    } else if (info.instalada === "desconhecida") {
      $("estadoAtualizacao").textContent = `Versão publicada: ${info.publicada}. O arquivo VERSION da instalação não foi encontrado.`;
    } else {
      $("estadoAtualizacao").textContent = `Você está na versão mais recente (${info.instalada}).`;
    }
  } catch (e) {
    if (e.status !== 401) $("estadoAtualizacao").textContent = "Não foi possível verificar atualizações agora.";
  } finally {
    botao.disabled = false;
  }
}
$("btnVerificarAtualizacao").addEventListener("click", verificarAtualizacao);

$("formLogin").addEventListener("submit", async ev => {
  ev.preventDefault();
  $("erroLogin").textContent = "";
  const b = $("btnEntrar"); b.disabled = true; b.textContent = "Entrando…";
  try {
    await chamar("entrar", { usuario: $("usuario").value.trim(), senha: $("senha").value });
    $("senha").value = "";
    await iniciar();
  } catch (e) {
    $("erroLogin").textContent = e.erro || "Não foi possível entrar.";
  } finally { b.disabled = false; b.textContent = "Entrar"; }
});

async function iniciar() {
  try {
    const j = await chamar("estado");
    $("login").hidden = true; $("app").hidden = false;
    receber(j);
    void verificarAtualizacao();
  } catch (e) { if (e.status !== 401) mostrarLogin(e.erro); }
}

async function sair() {
  try { await chamar("sair", {}); } catch (e) { /* ignora */ }
  mostrarLogin("Você saiu do painel.");
}
$("btnSair").addEventListener("click", sair);

// ---------------------------------------------------------------- abas
$("menu").addEventListener("click", ev => {
  const b = ev.target.closest("button[data-aba]");
  if (!b) return;
  for (const x of $("menu").querySelectorAll("button[data-aba]")) x.setAttribute("aria-selected", x === b);
  for (const p of document.querySelectorAll("[data-painel]")) p.hidden = p.dataset.painel !== b.dataset.aba;
  fecharMenuDia();
  if (b.dataset.aba === "auditoria") carregarAuditoria();
  if (b.dataset.aba === "acessos") carregarAcessos();
});

function renderTudo() {
  renderEscala(); renderColab(); renderFerias(); renderFeriados(); renderRegras(); renderMarca();
}

// ================================================================ ESCALA
function renderEscala() {
  const { a, m } = mesVisto;
  $("tituloMes").textContent = `${MESES[m]} ${a}`;
  const ini = `${a}-${String(m + 1).padStart(2, "0")}-01`;
  const fim = fimMes(a, m);
  const meses = S.config.meses_a_frente;
  $("horizonte").textContent = `${meses} ${meses > 1 ? "meses" : "mês"} à frente (gerado até ${br(S.config.gerado_ate)})`;
  const hoje = S.hoje;
  const dias = [];
  for (let n = dnum(ini); n <= dnum(fim); n++) dias.push(isoN(n));
  const t = $("grade");
  const cab = h("tr", {}, h("th", {}, "Colaborador"),
    dias.map(d => h("th", { class: (dsem(dnum(d)) === 6 ? "dom " : "") + (d === hoje ? "hoje" : ""), title: S.feriados[d] || "" },
      +d.slice(8), h("br"), SEMC[dsem(dnum(d))])),
    h("th", {}, "Resumo"));
  const linhas = S.funcionarios.map(f => {
    const manuais = new Set(S.manuais[f.id] || []);
    let trab = 0, folg = 0, horas = 0;
    const cels = dias.map(d => {
      const c = codigo(f, d);
      if (c === "t") { trab++; horas += regraEm(d).horas_dia || 0; }
      if (c === "f") folg++;
      const domingo = new Date(d + "T00:00:00Z").getUTCDay() === 0;
      const tit = `${primeiro(f.nome)} · ${br(d)} · ${c === "f" ? (S.feriados[d] ? (domingo ? "Folga no domingo e feriado: " : "Folga no feriado: ") + S.feriados[d] : (domingo ? "Folga no domingo" : ROT[c])) : (S.feriados[d] ? "Feriado: " + S.feriados[d] : ROT[c])}${manuais.has(d) ? " (marcada à mão)" : ""}`;
      return h("td", { class: `cel ${c}${manuais.has(d) ? " m" : ""}`, title: tit, dataset: { f: f.id, d }, tabindex: c === "n" ? null : "0" }, LETRA[c]);
    });
    const sit = f.desligamento ? `desligado ${br(f.desligamento)}` : (f.admissao && f.admissao > ini ? `admissão ${br(f.admissao)}` : f.sexo);
    return h("tr", {}, h("td", { class: "nome" }, primeiro(f.nome) + " " + f.nome.split(" ").slice(-1)[0].charAt(0) + f.nome.split(" ").slice(-1)[0].slice(1).toLowerCase(), h("small", {}, sit)),
      cels, h("td", { class: "resumo" }, `${trab} trab · ${folg} folgas${horas ? " · " + hm(horas) : ""}`));
  });
  const serv = h("tr", {}, h("td", { class: "nome" }, "Em serviço"), dias.map(d => {
    const n = S.funcionarios.filter(f => codigo(f, d) === "t").length;
    const aberto = !S.feriados[d] && S.funcionarios.some(f => ["t", "f"].includes(codigo(f, d)));
    const baixo = aberto && n < Math.max(1, regraEm(d).min_em_servico);
    return h("td", { class: "tot" + (baixo ? " baixo" : "") }, aberto ? n : "–");
  }), h("td"));
  t.replaceChildren(h("thead", {}, cab), h("tbody", {}, linhas, serv));

  const ul = $("problemas");
  const probs = S.problemas.filter(p => p.data >= S.hoje.slice(0, 8) + "01" || p.nivel === "erro");
  ul.replaceChildren(...(probs.length ? probs.slice(0, 200).map(p => h("li", { class: p.nivel }, p.texto))
    : [h("li", { class: "ok" }, "Tudo certo: nenhuma regra violada de hoje até " + br(S.config.gerado_ate) + ".")]));

  renderPdfForm();
  $("btnPdfMes").href = `${API}?r=pdf&de=${ini.slice(0, 7)}&ate=${ini.slice(0, 7)}`;
  const sel = $("mesesFrente");
  if (!sel.options.length) for (let i = 1; i <= 12; i++) sel.append(h("option", { value: i }, `${i} ${i > 1 ? "meses" : "mês"} à frente`));
  sel.value = S.config.meses_a_frente;
  if (!$("regerarDe").value) $("regerarDe").value = isoN(dnum(S.hoje) + 1);
}

$("mesAnt").onclick = () => { mesVisto.m--; if (mesVisto.m < 0) { mesVisto.m = 11; mesVisto.a--; } renderEscala(); };
$("mesProx").onclick = () => { mesVisto.m++; if (mesVisto.m > 11) { mesVisto.m = 0; mesVisto.a++; } renderEscala(); };

$("formRegerar").addEventListener("submit", async ev => {
  ev.preventDefault();
  const de = $("regerarDe").value;
  const ok = await modal("Refazer a escala?", h("p", {}, `As folgas automáticas a partir de ${br(de)} serão recalculadas (o que já passou e as folgas marcadas à mão ficam como estão).`), "Refazer");
  if (ok) acao("regerar", { de }, "Escala refeita.");
});
$("formHorizonte").addEventListener("submit", ev => { ev.preventDefault(); acao("config", { meses_a_frente: +$("mesesFrente").value }, "Configuração salva."); });

// ---- menu do dia
function fecharMenuDia() { $("menuDia").hidden = true; }
document.addEventListener("click", ev => { if (!ev.target.closest("#menuDia") && !ev.target.closest("td.cel")) fecharMenuDia(); });
document.addEventListener("keydown", ev => { if (ev.key === "Escape") { fecharMenuDia(); } });

$("grade").addEventListener("click", ev => { const td = ev.target.closest("td.cel"); if (td) abrirMenuDia(td); });
$("grade").addEventListener("keydown", ev => { if (ev.key === "Enter" || ev.key === " ") { const td = ev.target.closest("td.cel"); if (td) { ev.preventDefault(); abrirMenuDia(td); } } });

function abrirMenuDia(td) {
  const f = S.funcionarios.find(x => x.id === td.dataset.f);
  const d = td.dataset.d;
  const c = codigo(f, d);
  const manual = (S.manuais[f.id] || []).includes(d);
  const R = regraEm(d);
  const n = dnum(d), seg = n - dsem(n);
  const folgasSemana = [];
  for (let x = seg; x < seg + 7; x++) if (x !== n && codigo(f, isoN(x)) === "f") folgasSemana.push(isoN(x));
  const itens = [];
  const passado = d < S.hoje;
  const op = (texto, corpo, msg) => itens.push(h("button", { type: "button", role: "menuitem", onclick: () => { fecharMenuDia(); acao("folga", { func: f.id, data: d, ...corpo }, msg); } }, texto));
  if (c === "t" || c === "d" || (c === "h" && R.folga_em_feriado)) {
    for (const s of folgasSemana) op(`Mover para cá a folga de ${SEMC[dsem(dnum(s))]} ${brc(s)}`, { op: "marcar", substituir: [s] }, `Folga de ${primeiro(f.nome)} movida para ${brc(d)}.`);
    op(folgasSemana.length ? "Marcar folga extra neste dia" : "Marcar folga neste dia", { op: "marcar", substituir: [] }, `Folga marcada: ${primeiro(f.nome)} em ${brc(d)}.`);
  }
  if (c === "f") {
    op("Tirar folga e o gerador escolhe outro dia", { op: "tirar", regerar: true }, "Folga trocada pelo gerador.");
    op("Tirar folga (vira dia de trabalho)", { op: "tirar" }, `Folga de ${primeiro(f.nome)} em ${brc(d)} retirada.`);
  }
  if (manual || c === "f") op("Devolver esta semana ao gerador automático", { op: "auto" }, "Semana devolvida ao gerador.");
  const info = { d: "Domingo de descanso (empresa fechada no domingo).", v: "Colaborador de férias. Altere na aba Férias.", n: "Fora do quadro (antes da admissão ou após o desligamento).", h: "Feriado: " + (S.feriados[d] || "") + (R.folga_em_feriado ? "" : ". A regra atual não permite folga em feriado.") }[c];
  const menu = $("menuDia");
  menu.replaceChildren(h("div", { class: "cab" }, h("b", {}, `${primeiro(f.nome)} · ${SEMC[dsem(n)]} ${br(d)}`),
    (S.feriados[d] && c !== "h" ? "Feriado: " + S.feriados[d] + " · " : "") + ROT[c] + (manual ? " · marcada à mão" : "") + (passado ? " · dia já passou" : "")),
    ...(itens.length ? itens : [h("div", { class: "cab" }, info || "Sem ações para este dia.")]));
  const r = td.getBoundingClientRect();
  menu.hidden = false;
  const larg = menu.offsetWidth;
  menu.style.left = Math.max(8, Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - larg - 8)) + "px";
  menu.style.top = (window.scrollY + r.bottom + 4) + "px";
  const b = menu.querySelector("button"); if (b) b.focus();
}

// ---- PDF
function renderPdfForm() {
  const meses = [];
  for (let n = dnum(S.config.inicio); n <= dnum(S.config.gerado_ate); ) {
    const d = isoN(n);
    meses.push(d.slice(0, 7));
    n = dnum(fimMes(+d.slice(0, 4), +d.slice(5, 7) - 1)) + 1;
  }
  const rot = k => `${MESES[+k.slice(5) - 1]} ${k.slice(0, 4)}`;
  for (const id of ["pdfDe", "pdfAte"]) {
    const sel = $(id), v = sel.value;
    sel.replaceChildren(...meses.map(k => h("option", { value: k }, rot(k))));
    if (v && meses.includes(v)) sel.value = v;
    else sel.value = id === "pdfDe" ? (meses.find(k => k === S.hoje.slice(0, 7)) || meses[0]) : meses[meses.length - 1];
  }
  const sf = $("pdfFunc"), vf = sf.value;
  sf.replaceChildren(h("option", { value: "" }, "Todos os colaboradores"), ...S.funcionarios.map(f => h("option", { value: f.id }, f.nome)));
  sf.value = vf;
}
$("formPdf").addEventListener("submit", ev => {
  ev.preventDefault();
  const de = $("pdfDe").value, ate = $("pdfAte").value;
  if (ate < de) return aviso("falha", "O mês final é anterior ao inicial.");
  const f = $("pdfFunc").value;
  window.location.href = `${API}?r=pdf&de=${de}&ate=${ate}` + (f ? `&func=${encodeURIComponent(f)}` : "");
});

// ---- impressão
$("btnImprimir").addEventListener("click", () => {
  const { a, m } = mesVisto;
  const ini = `${a}-${String(m + 1).padStart(2, "0")}-01`, fim = fimMes(a, m);
  const fer = Object.entries(S.feriados).filter(([k]) => k >= ini && k <= fim);
  const R = regraEm(fim);
  const marcaEmp = document.querySelector(".js-empresa").textContent, marcaSub = document.querySelector(".js-subtitulo").textContent;
  const grade = $("grade").cloneNode(true);
  grade.removeAttribute("id");
  $("impressao").replaceChildren(
    h("div", { class: "imp-topo" }, h("img", { src: "../api.php?r=logo", alt: "" }), h("div", { class: "marca" }, h("b", {}, marcaEmp), marcaSub, h("br"), "Escala de Trabalho")),
    h("h2", {}, `ESCALA DE TRABALHO — ${MESES[m].toUpperCase()} ${a}`),
    h("p", { class: "dica" }, `${R.nome}` + (R.horario.entrada ? ` · ${R.horario.entrada}–${R.horario.almoco} e ${R.horario.retorno}–${R.horario.saida}` : "") +
      ` · F = folga · D = domingo · FER = feriado · FÉR = férias` + (fer.length ? " · Feriados: " + fer.map(([k, v]) => `${brc(k)} ${v}`).join("; ") : "")),
    grade,
    h("div", { class: "assin" }, h("div", {}, `${marcaEmp} — Responsável`), h("div", {}, "Ciente do(s) colaborador(es)")));
  window.print();
});

// ================================================================ COLABORADORES
function renderColab() {
  const t = $("tabColab");
  t.replaceChildren(h("tr", {}, ["Nome", "CPF", "Sexo", "Admissão", "Situação", ""].map(x => h("th", {}, x))),
    ...S.funcionarios.map(f => h("tr", { class: f.desligamento && f.desligamento < S.hoje ? "inativo" : "" },
      h("td", {}, f.nome), h("td", {}, cpfFmt(f.cpf)), h("td", {}, f.sexo), h("td", {}, f.admissao ? br(f.admissao) : "—"),
      h("td", {}, f.desligamento ? h("span", { class: "etq cinza" }, "Desligamento " + br(f.desligamento)) : h("span", { class: "etq" }, "Ativo")),
      h("td", { class: "acao" },
        h("button", { class: "sec mini", type: "button", onclick: () => editarColab(f) }, "Editar"),
        f.desligamento
          ? h("button", { class: "sec mini", type: "button", onclick: () => acao("func_desligar", { func: f.id, data: "" }, "Desligamento cancelado.") }, "Reativar")
          : h("button", { class: "sec mini", type: "button", onclick: () => desligar(f) }, "Desligar"),
        h("button", { class: "perigo", type: "button", onclick: () => excluir(f) }, "Excluir")))));
  const sel = $("feriasFunc"), atual = sel.value;
  sel.replaceChildren(...S.funcionarios.filter(f => !f.desligamento || f.desligamento >= S.hoje).map(f => h("option", { value: f.id }, f.nome)));
  if (atual) sel.value = atual;
}

function editarColab(f) {
  $("colabId").value = f.id; $("colabNome").value = f.nome; $("colabCpf").value = cpfFmt(f.cpf);
  $("colabSexo").value = f.sexo; $("colabAdm").value = f.admissao || "";
  $("tituloFormColab").textContent = "Editar: " + f.nome; $("colabCancelar").hidden = false;
  $("tituloFormColab").scrollIntoView({ behavior: "smooth", block: "center" });
  $("colabNome").focus({ preventScroll: true });
}
function limparColab() {
  $("formColab").reset(); $("colabId").value = "";
  $("tituloFormColab").textContent = "Incluir colaborador"; $("colabCancelar").hidden = true;
}
$("colabCancelar").onclick = limparColab;
$("colabCpf").addEventListener("input", e => {
  const d = e.target.value.replace(/\D/g, "").slice(0, 11);
  e.target.value = d.replace(/(\d{3})(\d)/, "$1.$2").replace(/(\d{3})\.(\d{3})(\d)/, "$1.$2.$3").replace(/(\d{3})\.(\d{3})\.(\d{3})(\d)/, "$1.$2.$3-$4");
});
$("formColab").addEventListener("submit", async ev => {
  ev.preventDefault();
  const id = $("colabId").value;
  if (!id && !$("colabAdm").value) { aviso("falha", "Informe a data de admissão."); return; }
  const j = await acao("func_salvar", { id, nome: $("colabNome").value, cpf: $("colabCpf").value, sexo: $("colabSexo").value, admissao: $("colabAdm").value },
    id ? "Colaborador atualizado." : "Colaborador incluído e escala refeita.");
  if (j) limparColab();
});
async function desligar(f) {
  const inp = h("input", { type: "date", class: "campo", value: S.hoje });
  if (!await modal("Desligar " + primeiro(f.nome), [h("p", {}, "Último dia de trabalho. Depois dessa data ele sai da escala (o histórico fica)."), inp], "Desligar")) return;
  if (!inp.value) return aviso("falha", "Informe a data.");
  acao("func_desligar", { func: f.id, data: inp.value }, "Desligamento registrado e escala refeita.");
}
async function excluir(f) {
  const inp = h("input", { class: "campo", placeholder: f.nome });
  if (!await modal("Excluir colaborador", [h("p", {}, "Isso apaga o colaborador, as folgas e as férias dele, inclusive do histórico. Para manter o histórico, use Desligar. Digite o nome completo para confirmar:"), h("p", {}, h("b", {}, f.nome)), inp], "Excluir de vez")) return;
  acao("func_excluir", { func: f.id, confirmacao: inp.value }, "Colaborador excluído.");
}

// ================================================================ FÉRIAS
function renderFerias() {
  const nome = id => (S.funcionarios.find(f => f.id === id) || { nome: "?" }).nome;
  $("tabFerias").replaceChildren(h("tr", {}, ["Colaborador", "Início", "Fim", "Dias", "Retorno", ""].map(x => h("th", {}, x))),
    ...S.ferias.slice().sort((a, b) => b.inicio.localeCompare(a.inicio)).map(v => h("tr", {},
      h("td", {}, nome(v.func)), h("td", {}, br(v.inicio)), h("td", {}, br(v.fim)), h("td", {}, dnum(v.fim) - dnum(v.inicio) + 1),
      h("td", {}, br(isoN(dnum(v.fim) + 1))),
      h("td", { class: "acao" }, h("button", { class: "perigo", type: "button", onclick: async () => {
        if (await modal("Remover férias?", h("p", {}, `${nome(v.func)}: ${br(v.inicio)} a ${br(v.fim)}. A escala desse período será refeita.`), "Remover")) acao("ferias_remover", { id: v.id }, "Férias removidas e escala refeita.");
      } }, "Remover")))));
  if (!S.ferias.length) $("tabFerias").append(h("tr", {}, h("td", { colspan: 6 }, "Nenhuma férias lançada.")));
}
const sincFim = () => { if ($("feriasIni").value && $("feriasDias").value) $("feriasFim").value = isoN(dnum($("feriasIni").value) + (+$("feriasDias").value) - 1); };
$("feriasIni").addEventListener("change", sincFim);
$("feriasDias").addEventListener("input", sincFim);
$("feriasFim").addEventListener("change", () => { if ($("feriasIni").value && $("feriasFim").value) $("feriasDias").value = dnum($("feriasFim").value) - dnum($("feriasIni").value) + 1; });
$("formFerias").addEventListener("submit", async ev => {
  ev.preventDefault();
  const j = await acao("ferias_add", { func: $("feriasFunc").value, inicio: $("feriasIni").value, fim: $("feriasFim").value }, "Férias lançadas e escala refeita.");
  if (j) { $("feriasIni").value = ""; $("feriasFim").value = ""; }
});

// ================================================================ FERIADOS
function renderFeriados() {
  $("sextaSanta").checked = !!S.feriados_cfg.sexta_santa;
  $("tituloAno").textContent = anoFer;
  const cfg = S.feriados_cfg;
  const doAno = Object.entries(S.proximos_feriados).filter(([k]) => k.startsWith(anoFer + "-"));
  const removidos = (cfg.removidos || []).filter(k => k.startsWith(anoFer + "-")).map(k => [k, cfg.fixos[k.slice(5)] || "Sexta-feira Santa", true]);
  const todos = [...doAno.map(([k, v]) => [k, v, false]), ...removidos].sort((a, b) => a[0].localeCompare(b[0]));
  const t = $("tabFeriados");
  t.replaceChildren(h("tr", {}, ["Data", "Dia", "Feriado", "Tipo", ""].map(x => h("th", {}, x))),
    ...todos.map(([k, v, rem]) => {
      const fixo = cfg.fixos[k.slice(5)] === v;
      const tipo = rem ? "Removido neste ano" : (cfg.extras[k] ? "Só neste ano" : (fixo ? "Todo ano" : "Data móvel"));
      return h("tr", { class: rem ? "inativo" : "" }, h("td", {}, br(k)), h("td", {}, SEMC[dsem(dnum(k))]), h("td", {}, v), h("td", {}, h("span", { class: "etq" + (rem ? " cinza" : "") }, tipo)),
        h("td", { class: "acao" }, rem
          ? h("button", { class: "sec mini", type: "button", onclick: () => acao("feriado_add", { data: k, nome: v }, "Feriado restaurado.") }, "Restaurar")
          : [h("button", { class: "sec mini", type: "button", onclick: async () => {
              if (await modal("Remover feriado?", h("p", {}, `${br(k)} — ${v}. Só neste ano. A escala será refeita.`), "Remover")) acao("feriado_remover", { data: k }, "Feriado removido.");
            } }, fixo ? "Remover neste ano" : "Remover"),
            fixo ? h("button", { class: "perigo", type: "button", onclick: async () => {
              if (await modal("Remover de todos os anos?", h("p", {}, `${v} deixa de ser feriado em todos os anos.`), "Remover sempre")) acao("feriado_remover", { data: k, anual: true }, "Feriado removido de todos os anos.");
            } }, "Remover sempre") : null]));
    }));
  if (!todos.length) t.append(h("tr", {}, h("td", { colspan: 5 }, "Nenhum feriado neste ano.")));
}
$("anoAnt").onclick = () => { anoFer--; renderFeriados(); };
$("anoProx").onclick = () => { anoFer++; renderFeriados(); };
$("sextaSanta").addEventListener("change", e => acao("sexta_santa", { ativo: e.target.checked }, "Configuração de feriado salva."));
$("formFeriado").addEventListener("submit", async ev => {
  ev.preventDefault();
  const j = await acao("feriado_add", { data: $("ferData").value, nome: $("ferNome").value, anual: $("ferAnual").checked }, "Feriado incluído e escala refeita.");
  if (j) $("formFeriado").reset();
});

// ================================================================ REGRAS
let regraEditando = null;
function renderRegras() {
  $("tabRegras").replaceChildren(h("tr", {}, ["A partir de", "Regra", "Resumo", ""].map(x => h("th", {}, x))),
    ...S.regras.map((r, i) => h("tr", {},
      h("td", {}, br(r.desde)), h("td", {}, h("b", {}, r.nome)),
      h("td", {}, `${r.folgas_semana} descanso(s)/semana · domingo ${r.domingo_aberto ? `aberto (F ${r.domingos_min.Feminino}–${r.domingos_max.Feminino}, M ${r.domingos_min.Masculino}–${r.domingos_max.Masculino} por mês)` : "fechado"} · folga em feriado: ${r.folga_em_feriado ? "sim" : "não"} · até ${r.max_descanso_seguido} dia(s) de descanso seguidos · até ${r.max_folgas_mesmo_dia} de folga por dia`),
      h("td", { class: "acao" },
        h("button", { class: "sec mini", type: "button", onclick: () => preencherRegra(r, true) }, "Editar"),
        i > 0 ? h("button", { class: "perigo", type: "button", onclick: async () => {
          if (await modal("Remover regra?", h("p", {}, `"${r.nome}" (desde ${br(r.desde)}). A regra anterior passa a valer e a escala é refeita.`), "Remover")) acao("regra_remover", { desde: r.desde }, "Regra removida.");
        } }, "Remover") : null))));
  if (!regraEditando) preencherRegra(S.regras[S.regras.length - 1], false);
}
function preencherRegra(r, editar) {
  regraEditando = editar ? r.desde : null;
  $("tituloRegra").textContent = editar ? `Editar regra de ${br(r.desde)}` : "Nova regra (copiada da atual)";
  const prox = dnum(S.hoje) + (7 - dsem(dnum(S.hoje)));
  $("rgDesde").value = editar ? r.desde : isoN(prox);
  $("rgDesde").readOnly = editar;
  $("rgNome").value = r.nome;
  $("rgFolgas").value = r.folgas_semana; $("rgSeguidos").value = r.max_descanso_seguido;
  $("rgMesmoDia").value = r.max_folgas_mesmo_dia; $("rgMinServ").value = r.min_em_servico;
  $("rgFeriado").checked = r.folga_em_feriado; $("rgDomAberto").checked = r.domingo_aberto;
  $("rgMinF").value = r.domingos_min.Feminino; $("rgMaxF").value = r.domingos_max.Feminino;
  $("rgMinM").value = r.domingos_min.Masculino; $("rgMaxM").value = r.domingos_max.Masculino;
  $("rgMinO").value = r.domingos_min.Outro; $("rgMaxO").value = r.domingos_max.Outro;
  $("rgEnt").value = r.horario.entrada; $("rgAlm").value = r.horario.almoco; $("rgRet").value = r.horario.retorno; $("rgSai").value = r.horario.saida;
  $("rgHoras").value = r.horas_dia ?? "";
  $("boxDomingos").hidden = !r.domingo_aberto;
  if (editar) $("formRegra").scrollIntoView({ behavior: "smooth" });
}
$("rgDomAberto").addEventListener("change", e => { $("boxDomingos").hidden = !e.target.checked; });
$("rgNova").onclick = () => preencherRegra(S.regras[S.regras.length - 1], false);
$("formRegra").addEventListener("submit", async ev => {
  ev.preventDefault();
  const corpo = {
    desde: $("rgDesde").value, nome: $("rgNome").value,
    folgas_semana: +$("rgFolgas").value, max_descanso_seguido: +$("rgSeguidos").value,
    max_folgas_mesmo_dia: +$("rgMesmoDia").value, min_em_servico: +$("rgMinServ").value,
    folga_em_feriado: $("rgFeriado").checked, domingo_aberto: $("rgDomAberto").checked,
    domingos_min: { Feminino: +$("rgMinF").value, Masculino: +$("rgMinM").value, Outro: +$("rgMinO").value },
    domingos_max: { Feminino: +$("rgMaxF").value, Masculino: +$("rgMaxM").value, Outro: +$("rgMaxO").value },
    horas_dia: $("rgHoras").value === "" ? "" : +$("rgHoras").value,
    horario: { entrada: $("rgEnt").value, almoco: $("rgAlm").value, retorno: $("rgRet").value, saida: $("rgSai").value },
  };
  const existe = S.regras.some(r => r.desde === corpo.desde);
  const passado = corpo.desde <= S.hoje;
  const ok = await modal(existe ? "Salvar alteração da regra?" : "Criar nova regra?",
    h("p", {}, `A regra "${corpo.nome}" vale a partir de ${br(corpo.desde)}. As folgas automáticas a partir de ${passado ? "amanhã" : br(corpo.desde)} serão recalculadas.` + (passado ? " Dias que já passaram não mudam." : "")), "Salvar e refazer");
  if (!ok) return;
  const j = await acao("regra_salvar", corpo, "Regra salva e escala refeita.");
  if (j) { regraEditando = null; renderRegras(); }
});

// ================================================================ MARCA
function renderMarca() {
  const m = S.config.marca || {};
  if (document.activeElement && $("formMarca").contains(document.activeElement)) return;
  $("mkEmpresa").value = m.empresa || ""; $("mkSub").value = m.subtitulo || ""; $("mkCor").value = (m.cor || "#F08E00").toLowerCase();
  window.aplicarMarca && window.aplicarMarca(m);
}
$("formMarca").addEventListener("submit", ev => {
  ev.preventDefault();
  acao("marca", { empresa: $("mkEmpresa").value, subtitulo: $("mkSub").value, cor: $("mkCor").value }, "Marca salva.");
});
$("formLogo").addEventListener("submit", ev => {
  ev.preventDefault();
  const arq = $("mkLogo").files[0];
  if (!arq) return;
  if (arq.size > 1024 * 1024) return aviso("falha", "Imagem grande demais (máx. 1 MB).");
  const r = new FileReader();
  r.onload = async () => {
    const b64 = String(r.result).split(",")[1];
    const j = await acao("logo", { imagem: b64 }, "Logo atualizado.");
    if (j) {
      const v = "&v=" + Date.now();
      document.querySelectorAll("img.js-logo, #logoAtual").forEach(i => { i.src = "../api.php?r=logo" + v; });
      $("formLogo").reset();
    }
  };
  r.readAsDataURL(arq);
});

// ================================================================ AUDITORIA
async function carregarAuditoria() {
  try {
    const l = await chamar("auditoria");
    $("tabAudit").replaceChildren(h("tr", {}, ["Quando", "Usuário", "IP", "O que"].map(x => h("th", {}, x))),
      ...l.map(x => h("tr", {}, h("td", {}, br(x.em.slice(0, 10)) + " " + x.em.slice(11, 16)), h("td", {}, x.usuario), h("td", {}, x.ip), h("td", {}, x.acao))));
  } catch (e) { if (e.status !== 401) aviso("falha", e.erro || "Erro ao carregar a auditoria."); }
}

// ================================================================ ACESSOS
let acessosCache = null;
function aparelho(ua) {
  if (!ua) return "—";
  const so = /iPhone|iPad/.test(ua) ? "iPhone/iPad" : /Android/.test(ua) ? "Android" : /Windows/.test(ua) ? "Windows" : /Mac OS X/.test(ua) ? "Mac" : /Linux/.test(ua) ? "Linux" : "Outro";
  const nav = /Edg\//.test(ua) ? "Edge" : /SamsungBrowser/.test(ua) ? "Samsung Internet" : /OPR\//.test(ua) ? "Opera" : /Chrome\//.test(ua) ? "Chrome" : /Firefox\//.test(ua) ? "Firefox" : /Safari\//.test(ua) ? "Safari" : /curl|wget|python/i.test(ua) ? "robô/script" : "outro";
  return `${so} · ${nav}`;
}
const quando = em => br(em.slice(0, 10)) + " " + em.slice(11, 16);
async function carregarAcessos() {
  try { acessosCache = await chamar("acessos"); }
  catch (e) { if (e.status !== 401) aviso("falha", e.erro || "Erro ao carregar os acessos."); return; }
  const res = new Map(acessosCache.resumo.map(r => [r.func, r]));
  $("tabAcessosResumo").replaceChildren(h("tr", {}, ["Colaborador", "Acessos", "Último acesso", "Aparelho"].map(x => h("th", {}, x))),
    ...S.funcionarios.map(f => {
      const r = res.get(f.id);
      return h("tr", { class: r ? "" : "inativo" }, h("td", {}, f.nome), h("td", {}, r ? r.total : 0),
        h("td", {}, r ? quando(r.ultimo) : h("span", { class: "etq cinza" }, "Nunca acessou")), h("td", {}, r ? aparelho(r.ua) : "—"));
    }));
  const sel = $("filtroAcesso"), v = sel.value;
  sel.replaceChildren(h("option", { value: "" }, "Todos os acessos"), h("option", { value: "!" }, "Só CPF não encontrado"),
    ...S.funcionarios.map(f => h("option", { value: f.id }, f.nome)));
  sel.value = v;
  renderAcessos();
}
function renderAcessos() {
  if (!acessosCache) return;
  const fil = $("filtroAcesso").value;
  const l = acessosCache.acessos.filter(a => !fil || (fil === "!" ? !a.ok : a.func === fil)).slice(0, 500);
  $("tabAcessos").replaceChildren(h("tr", {}, ["Quando", "Quem", "IP", "Aparelho"].map(x => h("th", {}, x))),
    ...l.map(a => h("tr", {}, h("td", {}, quando(a.em)),
      h("td", {}, a.ok ? a.nome : h("span", { class: "etq cinza" }, "CPF não encontrado " + (a.cpf || ""))),
      h("td", {}, a.ip), h("td", { title: a.ua || "" }, aparelho(a.ua)))));
  if (!l.length) $("tabAcessos").append(h("tr", {}, h("td", { colspan: 4 }, "Nenhum acesso registrado.")));
}
$("filtroAcesso").addEventListener("change", renderAcessos);
$("btnAtualizarAcessos").addEventListener("click", carregarAcessos);

// ================================================================ CONTA
$("formSenha").addEventListener("submit", async ev => {
  ev.preventDefault();
  if ($("sNova").value !== $("sNova2").value) return aviso("falha", "As senhas novas não conferem.");
  try {
    await chamar("senha", { atual: $("sAtual").value, nova: $("sNova").value });
    $("formSenha").reset();
    mostrarLogin("Senha trocada. Entre com a nova senha.");
  } catch (e) { if (e.status !== 401) aviso("falha", e.erro || "Erro ao trocar a senha."); }
});

// ---------------------------------------------------------------- inatividade: sai sozinho após 30 min
let ultimoUso = Date.now();
for (const ev of ["click", "keydown"]) document.addEventListener(ev, () => { ultimoUso = Date.now(); });
setInterval(() => { if (S && Date.now() - ultimoUso > 30 * 60 * 1000) sair(); }, 60 * 1000);

iniciar();
