/* Assistant IA : fenêtre de discussion avec les visiteurs (configurée depuis l'administration). */
(() => {
  'use strict';
  const cfg = window.MK_SHOP && window.MK_SHOP.assistant;
  if (!cfg) return;

  const B = window.MK_BASE || '';
  const KEY = 'mk_ai';
  const $ = (s, c = document) => c.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // l'historique est gardé dans la session du navigateur : il suit le client de page en page et disparaît à la fermeture du navigateur
  const load = () => { try { return JSON.parse(sessionStorage.getItem(KEY)) || {}; } catch (e) { return {}; } };
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify({ token: state.token, open: state.open, shown: state.shown, messages: state.messages.slice(-40) })); } catch (e) {} };
  const state = Object.assign({ token: null, open: false, shown: [], messages: [] }, load());
  try { localStorage.removeItem(KEY); } catch (e) {}

  /* ---------- texte du modèle → HTML sûr : tout est échappé, puis gras, listes et liens internes ---------- */
  function format(text) {
    let html = esc(text)
      .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
      .replace(/(^|\n)\s*[-•]\s+/g, '$1• ')
      .replace(/(^|[\s(])(\/(?:product|page|shop|cart|account|track-order|contact|brands|best-deals|new-arrivals|offres|blogs?)[A-Za-z0-9\-_/?=&%.;]*)/g, (m, pre, path) => `${pre}<a href="${B}${path.replace(/[.,;:!?]+$/, '')}">${path.replace(/[.,;:!?]+$/, '')}</a>${/[.,;:!?]+$/.test(path) ? path.match(/[.,;:!?]+$/)[0] : ''}`);
    // adresses complètes du site (https://…) : cliquables, uniquement vers ce même site
    html = html.replace(/(^|[\s(>])(https?:\/\/[^\s<)]+)/g, (m, pre, url) => {
      const tail = (url.match(/[.,;:!?]+$/) || [''])[0], clean = url.slice(0, url.length - tail.length);
      let same = false; try { same = new URL(clean.replace(/&amp;/g, '&')).origin === location.origin; } catch (e) {}
      return same ? `${pre}<a href="${clean}">${clean}</a>${tail}` : m;
    });
    return html.replace(/\n/g, '<br>');
  }

  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  const canListen = !!(cfg.voice && SR), canSpeak = !!(cfg.voice && 'speechSynthesis' in window);
  const norm = t => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

  const avatar = cfg.avatar
    ? `<img src="${esc(cfg.avatar)}" alt="">`
    : '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.6L18 9l-4.2 1.4L12 15l-1.8-4.6L6 9l4.2-1.4z"/><path d="M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8z"/></svg>';

  /* ---------- structure ---------- */
  const root = document.createElement('div');
  root.className = 'ai-root';
  root.dataset.side = cfg.position;
  root.innerHTML = `
    <button type="button" class="ai-launch" aria-haspopup="dialog" aria-expanded="false">
      <span class="ai-av">${avatar}</span>${cfg.label ? `<span class="ai-launch-t">${esc(cfg.label)}</span>` : ''}
    </button>
    <section class="ai-panel" role="dialog" aria-label="${esc(cfg.name)}" hidden>
      <header class="ai-head">
        <span class="ai-av">${avatar}</span>
        <span class="ai-who"><b>${esc(cfg.name)}</b><small>${esc(cfg.title)}</small></span>
        ${cfg.voice && canSpeak ? '<button type="button" class="ai-ic" data-ai-speak aria-pressed="false" title="Lire les réponses à voix haute" aria-label="Lire les réponses à voix haute"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5L6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg></button>' : ''}
        <button type="button" class="ai-ic" data-ai-reset title="Nouvelle conversation" aria-label="Nouvelle conversation"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5"/></svg></button>
        <button type="button" class="ai-ic" data-ai-close aria-label="Fermer"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </header>
      <div class="ai-body" aria-live="polite"></div>
      <div class="ai-chips"></div>
      <form class="ai-form" autocomplete="off">
        <textarea rows="1" maxlength="1000" placeholder="Écrivez votre message…" aria-label="Votre message"></textarea>
        ${cfg.voice && canListen ? '<button type="button" class="ai-mic" data-ai-mic aria-pressed="false" title="Dicter votre message" aria-label="Dicter votre message"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button>' : ''}
        <button class="ai-send" aria-label="Envoyer"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l14-7-5 14-2-6z"/></svg></button>
      </form>
      ${cfg.handoff ? `<a class="ai-human" href="${esc(cfg.handoff.url)}" target="_blank" rel="noopener">${esc(cfg.handoff.label)}</a>` : ''}
    </section>`;
  document.body.appendChild(root);

  const launch = $('.ai-launch', root), panel = $('.ai-panel', root), body = $('.ai-body', root), chips = $('.ai-chips', root);
  const form = $('.ai-form', root), input = $('textarea', form), sendBtn = $('.ai-send', form);
  let busy = false;

  const scroll = () => { body.scrollTop = body.scrollHeight; };

  // « Demander sur WhatsApp » : message pré-rempli avec le nom, le prix, la photo et le lien du produit
  function waLink(p) {
    const wa = (window.MK_SHOP || {}).whatsapp;
    if (!wa) return '';
    let image = '';
    try { image = p.image ? new URL(p.image, location.origin).href : ''; } catch (e) {}
    const msg = wa.productMessage.split('{product}').join(p.name + (p.variant ? ' ' + p.variant : '')).split('{price}').join(p.price).split('{image}').join(image).split('{link}').join(p.url);
    return `<a class="ai-wa" href="https://wa.me/${esc(wa.number)}?text=${encodeURIComponent(msg)}" target="_blank" rel="noopener">WhatsApp</a>`;
  }

  function cardHtml(p) {
    if (p.mini) return `<div class="ai-card is-mini">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<span class="ai-card-ph"></span>'}<div><b>${esc(p.name)}</b><small>${esc(p.variant)}</small><span class="ai-price">${esc(p.price)}</span></div></div>`;
    const buy = cfg.order && p.in_stock && !p.has_variants ? `<button type="button" class="ai-card-btn is-buy" data-buy="${esc(p.slug)}">${esc(cfg.order.buy || 'Commander')}</button>` : '';
    const action = p.has_variants
      ? `<a class="ai-card-btn" href="${esc(p.url)}">Choisir</a>`
      : `<span class="ai-card-acts">${buy}<button type="button" class="ai-card-btn${buy ? ' is-alt' : ''}" data-add="${esc(p.slug)}" ${p.in_stock ? '' : 'disabled'}>${p.in_stock ? 'Ajouter' : 'Rupture'}</button></span>`;
    return `<div class="ai-card">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<span class="ai-card-ph"></span>'}
      <div><a href="${esc(p.url)}"><b>${esc(p.name)}</b></a><small>${esc(p.variant)}</small><span class="ai-price">${esc(p.price)}${p.old_price ? ` <s>${esc(p.old_price)}</s>` : ''}</span>${waLink(p)}</div>${action}</div>`;
  }

  // article du blog : miniature, titre et rubrique, lien vers l'article
  function articleHtml(a) {
    return `<a class="ai-card is-article" href="${esc(a.url)}">${a.image ? `<img src="${esc(a.image)}" alt="" loading="lazy">` : '<span class="ai-card-ph"></span>'}<div><b>${esc(a.title)}</b>${a.tag ? `<small>${esc(a.tag)}</small>` : ''}<span class="ai-price">Lire l'article →</span></div></a>`;
  }

  function bubble(role, text, products = [], link = null, articles = []) {
    const links = [].concat(link || []);
    const el = document.createElement('div');
    el.className = `ai-msg ${role === 'u' ? 'is-user' : 'is-bot'}`;
    el.innerHTML = `<div class="ai-bub">${role === 'u' ? esc(text).replace(/\n/g, '<br>') : format(text)}</div>${products.length || articles.length ? `<div class="ai-cards">${products.map(cardHtml).join('')}${articles.map(articleHtml).join('')}</div>` : ''}${links.map(l => `<a class="ai-link-btn${l.wa ? ' is-wa' : ''}" href="${esc(l.u)}"${l.wa ? ' target="_blank" rel="noopener"' : ''}>${esc(l.t)}</a>`).join('')}`;
    body.appendChild(el);
    scroll();
    return el;
  }

  function render() {
    body.innerHTML = '';
    bubble('a', cfg.welcome);
    state.messages.forEach(m => bubble(m.r, m.t, m.p || [], m.l || null, m.a || []));
    refreshChips();
  }

  /* ---------- boutons de réponse rapide : suggestions, choix de l'étape en cours ou « Commander » ---------- */
  function refreshChips() {
    let list = [];
    if (flow) list = flow.chips || [];
    else if (!state.messages.length) list = (cfg.order && cartCount() > 0 ? [{ t: `${cfg.order.cta} (${cartCount()})`, act: 'order', primary: true }] : []).concat((cfg.suggestions || []).map(t => ({ t })));
    else if (cfg.order && cartCount() > 0) list = [{ t: `${cfg.order.cta} (${cartCount()})`, act: 'order', primary: true }];
    chips.innerHTML = '';
    list.forEach(c => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'ai-chip' + (c.primary ? ' is-primary' : ''); b.textContent = c.t;
      if (c.act) b.dataset.act = c.act;
      if (c.v !== undefined) b.dataset.v = c.v;
      chips.appendChild(b);
    });
    chips.hidden = !list.length;
  }

  /* hauteur réelle (clavier mobile ouvert) : le panneau suit la zone visible */
  const fitViewport = () => { const v = window.visualViewport; root.style.setProperty('--ai-vh', (v ? v.height : innerHeight) + 'px'); if (v && panel.style) panel.style.transform = v.offsetTop ? `translateY(${v.offsetTop}px)` : ''; };
  window.visualViewport?.addEventListener('resize', () => { if (!panel.hidden) { fitViewport(); const m = panel.querySelector('.ai-msgs, .ai-body'); if (m) m.scrollTop = m.scrollHeight; } });

  function setOpen(open) {
    panel.hidden = !open;
    root.classList.toggle('is-open', open);
    launch.setAttribute('aria-expanded', String(open));
    document.documentElement.classList.toggle('ai-lock', open && matchMedia('(max-width: 640px)').matches);
    state.open = open;
    if (open) { fitViewport(); render(); setTimeout(() => input.focus(), 60); save(); } else { stopVoice(); save(); }
  }

  // nouvelle conversation (bouton ↻) ; la session du navigateur, elle, efface tout à la fermeture du navigateur
  function resetChat() { flow = null; pendingOrder = false; state.token = null; state.messages = []; state.shown = []; save(); }

  /* ---------- voix : dictée (micro) et lecture des réponses (haut-parleur), via le navigateur ---------- */
  let rec = null, listening = false, speakOn = canSpeak && localStorage.getItem('mk_ai_speak') === '1', lastWasVoice = false;
  const speakBtn = $('[data-ai-speak]', root), micBtn = $('[data-ai-mic]', root);
  const paintVoice = () => { speakBtn?.setAttribute('aria-pressed', String(speakOn)); speakBtn?.classList.toggle('is-on', speakOn); micBtn?.setAttribute('aria-pressed', String(listening)); micBtn?.classList.toggle('is-rec', listening); };

  function stopVoice() {
    if (rec) { try { rec.abort(); } catch (e) {} }
    listening = false;
    if (canSpeak) speechSynthesis.cancel();
    paintVoice();
  }

  function spoken(text) {
    return String(text).replace(/\*\*/g, '').replace(/https?:\/\/\S+|\/(?:product|page|shop|cart|account|track-order|contact|brands|best-deals|new-arrivals|offres|blogs?)\S*/g, '').replace(/(^|\n)\s*[-•]\s+/g, '$1').replace(/\n+/g, '. ');
  }

  function speak(text) {
    if (!speakOn || !canSpeak || panel.hidden) return listenIfHandsFree();
    speechSynthesis.cancel();
    const u = new SpeechSynthesisUtterance(spoken(text));
    u.lang = cfg.voice.lang;
    const v = speechSynthesis.getVoices().find(x => x.lang && x.lang.toLowerCase().startsWith(cfg.voice.lang.slice(0, 2).toLowerCase()));
    if (v) u.voice = v;
    u.onend = u.onerror = listenIfHandsFree;
    speechSynthesis.speak(u);
  }

  // conversation mains libres : après la réponse lue à voix haute, le micro se rouvre tout seul
  function listenIfHandsFree() { if (speakOn && lastWasVoice && !panel.hidden && !busy && canListen) listen(); }

  // demande l'autorisation du micro au clic (le navigateur affiche sa propre fenêtre « Autoriser »)
  async function ensureMic() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return true;
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      stream.getTracks().forEach(tr => tr.stop());
      return true;
    } catch (e) { return false; }
  }

  async function listen() {
    if (!canListen || listening) return;
    if (canSpeak) speechSynthesis.cancel();
    await ensureMic(); // déclenche la demande d'autorisation du navigateur ; si elle est refusée, la dictée échoue sans message
    rec = new SR();
    rec.lang = cfg.voice.lang; rec.interimResults = true; rec.continuous = false; rec.maxAlternatives = 1;
    let finalText = '';
    rec.onresult = e => {
      let live = '';
      for (let i = e.resultIndex; i < e.results.length; i++) { const r = e.results[i]; if (r.isFinal) finalText += r[0].transcript; else live += r[0].transcript; }
      input.value = (finalText + live).trim();
    };
    rec.onerror = e => {
      listening = false; paintVoice();
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') { /* micro refusé : aucun message affiché */ }
      else if (e.error === 'no-speech') lastWasVoice = false;
    };
    rec.onend = () => {
      listening = false; paintVoice();
      const t = (finalText || input.value).trim();
      if (t) { input.value = ''; lastWasVoice = true; send(t); }
    };
    try { rec.start(); listening = true; paintVoice(); } catch (e) { listening = false; paintVoice(); }
  }

  // message d'information local (jamais envoyé au serveur ni enregistré)
  function note(text) { bubble('a', text); }

  // réponse de l'assistant produite dans le navigateur (étapes de la commande)
  function botSay(text, products = [], link = null, articles = []) {
    if (products.length && !products[0].mini) state.shown = products;
    state.messages.push({ r: 'a', t: text, p: products, l: link, a: articles }); save();
    bubble('a', text, products, link, articles);
    speak(text);
  }

  /* ---------- commande guidée : nom → téléphone → ville → adresse → paiement → confirmation ---------- */
  const MKs = () => window.MK && window.MK.store;
  const cartCount = () => { try { return MKs() ? MKs().count() : 0; } catch (e) { return 0; } };
  let CAT = {}; try { CAT = JSON.parse(document.getElementById('catalog').textContent); } catch (e) {}
  const fmt = n => (window.MK && window.MK.money ? window.MK.money(n) : window.mkMoney ? window.mkMoney(n) : String(n));
  const SHOPCFG = window.MK_SHOP || {};
  let flow = null, pendingOrder = false;
  const ORDER_INTENT = /(^|\s)(commander|je commande|je prends|je le prends|je l'?achete|acheter|(passer|passe|valider|valide) (ma |la )?commande)(\s|$|!|\.)/;
  const TRACKING = /suivi|suivre|ou en est|statut|colis|track/;
  const CANCEL = /(annul|abandon|laisse|laisser|non merci|plus tard|finalement|plus envie|je renonce|stop)/;
  const SOFT_ORDER = /(^|\s)(je veux|je voudrais|j'?en veux|j'?en prends|ajoute|ajouter|mets|mettre|prends|prendre|donne)(\s|$)/;

  const t = key => (cfg.order && cfg.order.texts[key]) || '';
  const zoneFor = city => (SHOPCFG.zones || []).find(z => norm(z.name) === norm(city) || norm(city).includes(norm(z.name)) || norm(z.name).includes(norm(city)));

  function totals() {
    const st = MKs(); const sub = Object.entries(st.cart).reduce((a, [k, q]) => a + (CAT[k] ? CAT[k].price * q : 0), 0);
    const z = flow && flow.d.city ? zoneFor(flow.d.city) : null;
    const fee = z ? z.fee : (SHOPCFG.shipping || {}).fee || 0, free = z ? z.free_threshold : (SHOPCFG.shipping || {}).freeFrom || 0;
    const ship = free > 0 && sub >= free ? 0 : fee;
    return { sub, ship, grand: sub + ship, delay: z && z.delay, pending: !!(flow && flow.d.city) && !z && (SHOPCFG.zones || []).length > 0 };
  }

  // ajoute au panier (avec les contrôles de stock du site) un produit montré dans le chat
  function addToCart(slug, qty = 1) {
    for (let i = 0; i < qty; i++) { const b = document.createElement('button'); b.hidden = true; b.dataset.add = slug; document.body.appendChild(b); b.click(); b.remove(); }
  }

  // le produit visé par « je prends le … » parmi ceux que l'assistant vient de montrer
  function pickShown(text) {
    const shown = (state.shown || []).filter(p => p.in_stock && !p.has_variants);
    if (!shown.length) return null;
    const low = norm(text);
    const named = shown.filter(p => norm(p.name).split(/[^a-z0-9]+/).filter(w => w.length > 3).some(w => low.includes(w)));
    if (named.length === 1) return named[0];
    return shown.length === 1 ? shown[0] : null;
  }

  function startOrder(text = '') {
    if (!cfg.order) return false;
    if (!cartCount()) {
      const p = pickShown(text);
      if (p) { const q = (text.match(/(?:^|\s)(\d{1,2})(?:\s|$)/) || [])[1]; addToCart(p.slug, Math.min(+q || 1, 20)); }
    }
    if (!cartCount()) { pendingOrder = true; botSay(t('empty'), (state.shown || []).filter(p => !p.mini).slice(0, 3)); return true; }
    pendingOrder = false;
    const user = SHOPCFG.user || {};
    flow = { step: 'name', d: { name: user.name || '', phone: user.phone || '', city: '', address: '', email: user.email ? user.email : null, payment: '' }, chips: [] };
    next();
    return true;
  }

  function fill(text) { return text.replace('{name}', (flow.d.name || '').split(' ')[0]); }

  function next() {
    const d = flow.d, pays = cfg.order.payments;
    if (!d.name) flow.step = 'name';
    else if (!d.phone) flow.step = 'phone';
    else if (!d.city) flow.step = 'city';
    else if (!d.address) flow.step = 'address';
    else if (d.email === null) flow.step = 'email';
    else if (!d.payment) {
      if (pays.length === 1) { d.payment = pays[0].value; return next(); }
      flow.step = 'payment';
    } else flow.step = 'confirm';
    ask();
  }

  function ask() {
    const d = flow.d; flow.chips = [];
    if (flow.step === 'name') botSay(t('ask_name'));
    if (flow.step === 'phone') botSay(fill(t('ask_phone')));
    if (flow.step === 'city') {
      botSay(fill(t('ask_city')));
      const other = cfg.order.restrictToZones ? [] : [{ t: 'Autre ville', act: 'other_city' }];
      flow.chips = (SHOPCFG.zones || []).slice(0, 10).map(z => ({ t: z.name, act: 'answer', v: z.name })).concat(other, flow.chips);
    }
    if (flow.step === 'address') botSay(t('ask_address'));
    if (flow.step === 'email') { botSay(t('ask_email')); flow.chips = [{ t: 'Passer', act: 'skip' }].concat(flow.chips); }
    if (flow.step === 'payment') {
      botSay(t('ask_payment'));
      flow.chips = cfg.order.payments.map(m => ({ t: m.label, act: 'answer', v: m.label })).concat(flow.chips);
    }
    if (flow.step === 'confirm') {
      const tt = totals(), st = MKs();
      const lines = Object.entries(st.cart).filter(([k]) => CAT[k]).map(([k, q]) => `- ${q} × **${CAT[k].name}**${CAT[k].variant ? ' (' + CAT[k].variant + ')' : ''} — ${fmt(CAT[k].price * q)}`).join('\n');
      const pay = (cfg.order.payments.find(m => m.value === d.payment) || {}).label || '';
      botSay(`Voici le récapitulatif :\n${lines}\n- Livraison à **${d.city}** : ${tt.ship ? fmt(tt.ship) : tt.pending ? 'non incluse : la boutique vous confirmera son montant avant l’envoi' : 'offerte'}${tt.delay ? ' (' + tt.delay + ')' : ''}\n- Paiement : **${pay}**\n\n**Total : ${fmt(tt.grand)}**\n\n${t('reassurance')}`, Object.entries(st.cart).filter(([k]) => CAT[k]).map(([k, q]) => ({ mini: true, name: q + ' × ' + CAT[k].name, variant: CAT[k].variant || '', price: fmt(CAT[k].price * q), image: CAT[k].image || null })));
      flow.chips = [{ t: 'Oui, je confirme', act: 'confirm', primary: true }, { t: 'Modifier mes infos', act: 'edit' }];
    }
    refreshChips();
  }

  // renvoie true quand le message a été pris en charge par la commande guidée
  function handleStep(text) {
    const d = flow.d, low = norm(text);
    if (CANCEL.test(low)) { holdBack(); return true; }
    if (/\?\s*$/.test(text.trim()) || /^(pourquoi|comment|combien|est-ce|quand|puis-je|peut-on|c'est quoi)\b/.test(low)) return false;

    if (flow.step === 'name') {
      if (text.trim().length < 2) { botSay('Pouvez-vous me donner votre nom pour la livraison ?'); return true; }
      d.name = text.trim().replace(/\s+/g, ' ').slice(0, 80);
    } else if (flow.step === 'phone') {
      const digits = text.replace(/[^\d+]/g, '');
      if (digits.replace(/\D/g, '').length < 8) { botSay('Ce numéro semble incomplet. Pouvez-vous le redonner avec tous ses chiffres ?'); return true; }
      d.phone = digits;
    } else if (flow.step === 'city') {
      const z = zoneFor(text);
      if (cfg.order.restrictToZones && (SHOPCFG.zones || []).length && !z) { botSay('Nous livrons à : ' + SHOPCFG.zones.map(x => x.name).join(', ') + '. Dans laquelle êtes-vous ?'); return true; }
      d.city = (z ? z.name : text.trim()).slice(0, 80);
    } else if (flow.step === 'address') {
      if (text.trim().length < 5) { botSay('Pouvez-vous préciser un peu plus (quartier, rue, repère) pour que le livreur vous trouve ?'); return true; }
      d.address = text.trim().slice(0, 250);
    } else if (flow.step === 'email') {
      if (/^(passer|non|pas d|skip|aucun)/.test(low)) d.email = '';
      else if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(text.trim())) d.email = text.trim().toLowerCase();
      else { botSay('Cette adresse e-mail semble incorrecte. Redonnez-la, ou touchez « Passer ».'); return true; }
    } else if (flow.step === 'payment') {
      const m = cfg.order.payments.find(x => low.includes(norm(x.label)) || norm(x.label).includes(low));
      if (!m) { botSay('Je n’ai pas reconnu ce moyen de paiement. Choisissez parmi : ' + cfg.order.payments.map(x => x.label).join(', ') + '.'); return true; }
      d.payment = m.value;
    } else if (flow.step === 'confirm') {
      if (/^(oui|ok|d'accord|daccord|confirme|valide|go|c'est bon|parfait|yes)/.test(low)) { submitOrder(); return true; }
      if (/^(non|modifier|changer|corrige)/.test(low)) { editFlow(); return true; }
      botSay('Dites « oui » pour confirmer votre commande, ou « modifier » pour changer vos informations.'); return true;
    }
    next();
    return true;
  }

  // le client hésite ou veut renoncer : on le rassure et on reprend l'étape ; s'il insiste une seconde fois, on le laisse partir sans le retenir
  function holdBack() {
    flow.tries = (flow.tries || 0) + 1;
    if (flow.tries >= 2) { cancelFlow(); return; }
    botSay(t('cancel') || 'Je comprends. Dites-moi ce qui vous retient et je m’en occupe.');
    setTimeout(ask, 500);
  }

  function cancelFlow() { flow = null; botSay('Pas de souci, votre panier reste prêt : vous pouvez commander quand vous voulez.'); refreshChips(); }
  function editFlow() { const d = flow.d; d.name = d.phone = d.city = d.address = d.payment = ''; d.email = null; botSay('D’accord, reprenons depuis le début.'); next(); }

  let submitting = false;
  async function submitOrder() {
    if (submitting) return;
    submitting = true; busy = true; sendBtn.disabled = true; flow.chips = []; refreshChips();
    const typing = document.createElement('div');
    typing.className = 'ai-msg is-bot'; typing.innerHTML = '<div class="ai-bub ai-typing"><i></i><i></i><i></i></div>';
    body.appendChild(typing); scroll();
    const d = flow.d, st = MKs();
    let coupon = ''; try { coupon = JSON.parse(localStorage.getItem('mk_coupon')) || ''; } catch (e) {}
    try {
      const res = await fetch(SHOPCFG.endpoints.checkout, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': SHOPCFG.token },
        body: JSON.stringify({ name: d.name, phone: d.phone, phone_country: (SHOPCFG.phone || {}).default, city: d.city, address: d.address, email: d.email || null, payment_method: d.payment, items: st.cart, coupon_code: coupon || null }),
      });
      const data = await res.json().catch(() => ({}));
      typing.remove();
      if (!res.ok) {
        const msg = (data.errors && Object.values(data.errors)[0][0]) || data.message || 'Votre commande n’a pas pu être enregistrée.';
        // un champ refusé est redemandé : on repart de l'étape concernée
        const field = data.errors && Object.keys(data.errors)[0];
        if (field && d[field] !== undefined) d[field] = '';
        else if (field === 'payment_method') d.payment = '';
        botSay(msg); next();
      } else {
        st.cart = {}; try { localStorage.setItem('mk_coupon', '""'); } catch (e) {} st.sync();
        flow = null;
        const links = [{ t: 'Voir ma commande', u: data.redirect }];
        if (data.whatsapp && cfg.order.whatsappLabel) links.unshift({ t: cfg.order.whatsappLabel, u: data.whatsapp, wa: true });
        botSay(t('done').replace('{number}', data.number).replace('{total}', fmt(data.total)), [], links);
        if (SHOPCFG.confetti && window.MKUI && MKUI.confetti) MKUI.confetti({ count: 80, duration: 2200 });
      }
    } catch (e) {
      typing.remove(); botSay('Connexion impossible. Vérifiez votre réseau puis dites « oui » pour réessayer.'); flow.step = 'confirm'; flow.chips = [{ t: 'Oui, je confirme', act: 'confirm', primary: true }]; refreshChips();
    }
    submitting = false; busy = false; sendBtn.disabled = false; refreshChips();
  }

  async function send(text) {
    text = text.trim();
    if (!text || busy) return;
    busy = true; sendBtn.disabled = true; chips.hidden = true;
    const maskable = flow && ['phone', 'address', 'email'].includes(flow.step);
    const HIDDEN = { phone: 'Numéro de téléphone saisi', address: 'Adresse de livraison saisie', email: 'Adresse e-mail saisie' };
    state.messages.push({ r: 'u', t: maskable ? HIDDEN[flow.step] : text }); save();
    bubble('u', text); // le client voit ce qu'il a saisi ; seule la copie conservée sur l'appareil est masquée
    if (cfg.order) {
      const low = norm(text), asks = /\?\s*$/.test(text.trim());
      // la commande guidée prend la main ; quoi qu'il arrive, l'assistant ne reste jamais bloqué
      let handled = false;
      try { handled = flow ? handleStep(text) : (!asks && !TRACKING.test(low) && !CANCEL.test(low) && (ORDER_INTENT.test(low) || (SOFT_ORDER.test(low) && (state.shown || []).length)) && startOrder(text)); }
      catch (err) { console.error(err); handled = true; try { botSay('Un petit souci est survenu. Réessayez dans un instant.'); } catch (e2) {} }
      if (handled) { if (!submitting) { busy = false; sendBtn.disabled = false; } try { refreshChips(); } catch (e3) {} return; }
    }
    const typing = document.createElement('div');
    typing.className = 'ai-msg is-bot'; typing.innerHTML = '<div class="ai-bub ai-typing"><i></i><i></i><i></i></div>';
    body.appendChild(typing); scroll();

    let reply = '', products = [], articles = [];
    try {
      const res = await fetch(cfg.endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.MK_SHOP.token },
        body: JSON.stringify({ message: text, conversation: state.token }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.status === 429) reply = 'Vous écrivez très vite : patientez quelques secondes avant de poser votre prochaine question.';
      else if (res.status === 422) reply = (data.errors && Object.values(data.errors)[0][0]) || 'Votre message n’a pas pu être envoyé.';
      else if (!res.ok) reply = 'Je rencontre un souci technique. Réessayez dans un instant.';
      else { reply = data.reply; products = data.products || []; articles = data.articles || []; if (data.conversation) state.token = data.conversation; }
    } catch (e) {
      reply = 'Connexion impossible. Vérifiez votre réseau puis réessayez.';
    }

    typing.remove();
    if (products.length) state.shown = products;
    state.messages.push({ r: 'a', t: reply, p: products, a: articles }); save();
    bubble('a', reply, products, null, articles);
    busy = false; sendBtn.disabled = false; input.focus();
    speak(reply);
    // une question posée pendant la commande : on y répond, puis on reprend l'étape en cours
    if (flow) setTimeout(ask, 400); else refreshChips();
  }

  /* ---------- événements ---------- */
  launch.addEventListener('click', () => setOpen(panel.hidden));
  $('[data-ai-close]', root).addEventListener('click', () => { setOpen(false); launch.focus(); });
  $('[data-ai-reset]', root).addEventListener('click', () => { stopVoice(); resetChat(); render(); input.focus(); });
  // « Commander » sur une fiche : ajoute au panier puis lance la commande guidée
  body.addEventListener('click', e => {
    const b = e.target.closest('[data-buy]'); if (!b || busy || flow) return;
    const slug = b.dataset.buy, p = (state.shown || []).find(x => x.slug === slug);
    if (!(MKs().cart[slug] > 0)) addToCart(slug, 1);
    if (!cartCount()) return;
    bubble('u', (cfg.order.buy || 'Commander') + (p ? ' : ' + p.name : ''));
    startOrder();
  });
  chips.addEventListener('click', e => {
    const c = e.target.closest('.ai-chip'); if (!c) return;
    const act = c.dataset.act;
    if (act === 'order') { bubble('u', c.textContent.replace(/\s*\(\d+\)$/, '')); startOrder(); }
    else if (act === 'cancel') { if (flow) cancelFlow(); }
    else if (act === 'confirm') { send('oui'); }
    else if (act === 'edit') { if (flow) editFlow(); }
    else if (act === 'skip') send('passer');
    else if (act === 'other_city') { bubble('u', c.textContent); botSay('D’accord ! Quelle est votre ville ? Précisez-la dans le champ ci-dessous.'); flow.chips = []; refreshChips(); input.focus(); }
    else if (act === 'answer') send(c.dataset.v);
    else send(c.textContent);
  });
  micBtn?.addEventListener('click', () => { if (listening) { rec && rec.stop(); } else { lastWasVoice = true; listen(); } });
  speakBtn?.addEventListener('click', () => {
    speakOn = !speakOn; try { localStorage.setItem('mk_ai_speak', speakOn ? '1' : '0'); } catch (e) {}
    if (!speakOn && canSpeak) speechSynthesis.cancel();
    paintVoice();
  });
  // le panier change (ajout depuis une fiche du chat) : le bouton « Commander » suit, et une commande attendue démarre
  addEventListener('mk:cart', () => {
    if (panel.hidden) return;
    if (pendingOrder && cartCount() > 0 && !flow) { pendingOrder = false; botSay('Excellent choix ! Votre panier est prêt. On finalise ensemble ? Ça ne prend qu’une minute.'); }
    refreshChips();
  });
  form.addEventListener('submit', e => { e.preventDefault(); const t = input.value; input.value = ''; input.style.height = ''; send(t); });
  input.addEventListener('input', () => { lastWasVoice = false; });
  input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  input.addEventListener('input', () => { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) { setOpen(false); launch.focus(); } });
  paintVoice();
  if (state.open) setOpen(true);
  window.MKAssistant = { order: () => { setOpen(true); startOrder(); }, open: () => setOpen(true), ask: t => { setOpen(true); send(t); } };
})();
