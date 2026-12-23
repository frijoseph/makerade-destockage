/* Promotion form: product picker and per-product advantages. */
(() => {
  const source = document.getElementById('promo-data');
  if (!source) return;
  const DATA = JSON.parse(source.textContent);
  const rows = document.getElementById('promo-rows');
  const list = document.getElementById('promo-products');
  const byId = new Map(DATA.products.map(p => [String(p.id), p]));
  const byLabel = new Map(DATA.products.map(p => [p.label, p]));
  DATA.products.forEach(p => { const o = document.createElement('option'); o.value = p.label; list.appendChild(o); });

  let productIndex = 0;

  const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstChild; };

  // a text input showing the product name, a hidden input sending its id
  function picker(name, id, onPick) {
    const wrap = el('<span><input type="text" list="promo-products" placeholder="Tapez le nom ou la référence" autocomplete="off"><input type="hidden"></span>');
    const [text, hidden] = wrap.children;
    hidden.name = name;
    const product = byId.get(String(id ?? ''));
    if (product) { text.value = product.label; hidden.value = product.id; }
    text.addEventListener('input', () => {
      const found = byLabel.get(text.value);
      hidden.value = found ? found.id : '';
      text.setCustomValidity(found || !text.value ? '' : 'Choisissez un produit dans la liste.');
      onPick && onPick(found);
    });
    return wrap;
  }

  function field(label, control) {
    const wrap = el('<label class="field"><span></span></label>');
    wrap.firstChild.textContent = label;
    wrap.appendChild(control);
    return wrap;
  }

  function number(name, value, min, max, step = 1) {
    const input = el('<input type="number">');
    Object.assign(input, { name, min, max, step });
    if (value !== null && value !== undefined) input.value = value;
    return input;
  }

  function addRule(box, prefix, rule, product) {
    const n = box.dataset.next = Number(box.dataset.next || 0) + 1;
    const base = `${prefix}[rules][${n}]`;
    const line = el('<div class="form-grid" style="border-top:1px solid var(--line,#e5e7eb);padding-top:12px"></div>');

    const type = el('<select></select>');
    type.name = `${base}[type]`;
    Object.entries(DATA.types).forEach(([value, label]) => type.add(new Option(label, value)));
    type.value = rule.type || 'lot';
    line.appendChild(field('Avantage', type));

    const qtyField = field('Quantité à acheter', number(`${base}[min_qty]`, rule.min_qty ?? 2, 1, 999));
    qtyField.querySelector('input').required = true;
    line.appendChild(qtyField);

    const value = field('Prix du lot', number(`${base}[value]`, rule.value, 1, 999999999, 'any'));
    line.appendChild(value);

    const variant = el('<select></select>');
    variant.name = `${base}[gift_variant_id]`;
    const variantField = field('Option du produit offert', variant);
    const fillVariants = (gift, selected) => {
      variant.innerHTML = '';
      const variants = gift?.variants || [];
      variant.add(new Option(variants.length ? 'Choisir…' : '—', ''));
      variants.forEach(v => variant.add(new Option(v.name, v.id)));
      variant.value = selected || '';
      variantField.dataset.has = variants.length ? '1' : '';
      refresh();
    };

    const giftId = rule.gift_product_id ?? product?.id ?? '';
    const giftPicker = picker(`${base}[gift_product_id]`, giftId, gift => fillVariants(gift));
    const giftField = field('Produit offert (le même ou un autre)', giftPicker);
    line.appendChild(giftField);
    line.appendChild(variantField);
    const giftQty = field('Quantité offerte', number(`${base}[gift_qty]`, rule.gift_qty ?? 1, 1, 99));
    const max = field('Fois maximum par commande (vide = sans limite)', number(`${base}[max_times]`, rule.max_times, 1, 99));
    line.appendChild(giftQty);
    line.appendChild(max);

    const remove = el('<button type="button" class="btn btn-light btn-sm">Retirer cet avantage</button>');
    remove.addEventListener('click', () => line.remove());
    line.appendChild(remove);

    function refresh() {
      const gift = type.value === 'gift';
      const money = type.value === 'lot' || type.value === 'percent';
      value.hidden = !money;
      value.querySelector('span').textContent = type.value === 'percent' ? 'Remise (%)' : 'Prix total du lot';
      [giftField, giftQty, max].forEach(f => { f.hidden = !gift; });
      variantField.hidden = !gift || !variantField.dataset.has;
    }
    type.addEventListener('change', refresh);
    fillVariants(byId.get(String(giftId)), rule.gift_variant_id);
    box.appendChild(line);
  }

  function addProduct(row) {
    const prefix = `products[${productIndex++}]`;
    const card = el('<div class="card" style="padding:14px"></div>');
    const price = el('<small class="muted"></small>');
    const rules = el('<div class="stack"></div>');
    const showPrice = p => { price.textContent = p ? `Prix normal : ${new Intl.NumberFormat('fr-FR').format(p.price)} ${DATA.money.symbol ?? DATA.money.currency ?? ''}` : ''; };
    const product = byId.get(String(row.product_id ?? ''));
    card.appendChild(field('Produit', picker(`${prefix}[product_id]`, row.product_id, showPrice)));
    card.appendChild(price);
    showPrice(product);
    card.appendChild(rules);
    const actions = el('<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px"></div>');
    const add = el('<button type="button" class="btn btn-light btn-sm">Ajouter un avantage</button>');
    const drop = el('<button type="button" class="btn btn-light btn-sm">Retirer ce produit</button>');
    add.addEventListener('click', () => addRule(rules, prefix, { type: 'gift' }, byId.get(card.querySelector('input[type=hidden]').value)));
    drop.addEventListener('click', () => card.remove());
    actions.append(add, drop);
    card.appendChild(actions);
    (row.rules && row.rules.length ? row.rules : [{ type: 'lot' }]).forEach(rule => addRule(rules, prefix, rule, product));
    rows.appendChild(card);
  }

  document.getElementById('promo-add').addEventListener('click', () => addProduct({}));
  (DATA.rows.length ? DATA.rows : [{}]).forEach(row => addProduct({ ...row, rules: Object.values(row.rules || []) }));
})();
