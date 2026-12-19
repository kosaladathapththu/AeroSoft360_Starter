import { FormEvent, useRef, useState } from 'react';
import { ChevronDown, Plus, Trash2, ArrowLeft, ChevronRight, Check } from 'lucide-react';
import OrderCustomerPicker from './OrderCustomerPicker';
import { emptyPortalArticle, isPriced, itemColours, packColours, portalLineSummary, portalOrderLines, portalPacks } from './sales-po-draft';
import type { PortalArticle, PortalCustomer, PortalDraftArticle, PortalItem } from './sales-po-draft';

const money = (value: number) => new Intl.NumberFormat('en-LK', { style: 'currency', currency: 'LKR' }).format(value);
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Colombo' });

export default function SalesPoEntry({ articles, items, customers, name, initialArticleId, busy, submitOrder, onDirty }: {
  articles: PortalArticle[]; items: PortalItem[]; customers: PortalCustomer[]; name: string; initialArticleId: number;
  busy: boolean; submitOrder: (body: unknown) => Promise<void>; onDirty: (dirty: boolean) => void;
}) {
  const [step, setStep] = useState(1), [error, setError] = useState('');
  const [customerId, setCustomerId] = useState(0), [reference, setReference] = useState('');
  const [date, setDate] = useState(today), [saleType, setSaleType] = useState('credit'), [cash, setCash] = useState('');
  const [drafts, setDrafts] = useState<PortalDraftArticle[]>(() => [emptyPortalArticle(1, initialArticleId, items)]);
  const [openArticle, setOpenArticle] = useState<number | null>(1);
  const sequence = useRef(1), form = useRef<HTMLFormElement>(null), heading = useRef<HTMLDivElement>(null);
  const summaries = drafts.map(d => portalLineSummary(d, items));
  const total = summaries.reduce((sum, s) => sum + s.total, 0), pieces = summaries.reduce((sum, s) => sum + s.pieces, 0);
  const customer = customers.find(c => Number(c.id) === customerId);
  const update = (key: number, change: Partial<PortalDraftArticle>) => {
    onDirty(true); setDrafts(old => old.map(d => d.key === key ? { ...d, ...change } : d)); setError('');
  };
  function navigate(value: number) {
    setStep(value); setError('');
    requestAnimationFrame(() => { heading.current?.focus(); heading.current?.scrollIntoView({ block: 'start', behavior: 'smooth' }); });
  }
  function validate(value: number) {
    const controls = form.current?.querySelectorAll<HTMLInputElement | HTMLSelectElement>(`[data-sp-step="${value}"] input, [data-sp-step="${value}"] select`);
    for (const control of controls || []) {
      if (!control.disabled && !control.checkValidity()) {
        const key = Number(control.closest('[data-article-key]')?.getAttribute('data-article-key'));
        if (key) setOpenArticle(key);
        setError(control.validationMessage || 'Complete the highlighted field.');
        requestAnimationFrame(() => { control.scrollIntoView({ block: 'center' }); control.reportValidity(); });
        return false;
      }
    }
    if (value === 1 && !customer) { setError('Choose a customer from the list.'); return false; }
    if (value === 2) {
      try { portalOrderLines(drafts, items); }
      catch (e) { setError((e as Error).message); return false; }
      if (saleType === 'mixed' && (!(Number(cash) > 0) || Number(cash) >= total)) {
        setError('Cash amount must be greater than zero and less than the PO total.'); return false;
      }
    }
    return true;
  }
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy) return;
    if (step < 3) { if (validate(step)) navigate(step + 1); return; }
    if (!validate(1)) { setStep(1); return; }
    if (!validate(2)) { setStep(2); return; }
    try {
      await submitOrder({ customer_id: customerId, customer_po_reference: reference, po_date: date,
        sale_type: saleType, cash_amount: saleType === 'mixed' ? Number(cash) : undefined,
        lines: portalOrderLines(drafts, items) });
    } catch (e) { setError((e as Error).message); }
  }
  return <form ref={form} onSubmit={submit} noValidate className="sp-order-entry">
    <div ref={heading} tabIndex={-1} className="sp-order-heading"><h2>Create customer PO</h2><p>Choose the customer, add articles, then review your order.</p></div>
    <ol className="sp-order-steps" aria-label="Order progress">{['Customer', 'Items', 'Review'].map((label, index) => <li key={label} aria-current={step === index + 1 ? 'step' : undefined} className={step > index + 1 ? 'complete' : ''}><b>{step > index + 1 ? <Check size={16} /> : index + 1}</b>{label}</li>)}</ol>
    {error && <div className="sp-error" role="alert">{error}</div>}
    <fieldset disabled={busy} className="sp-order-fields">
      <section data-sp-step="1" hidden={step !== 1} className="sp-card">
        <h2>Who is this order for?</h2><p className="sp-muted">Choose a customer and check the order details.</p>
        <OrderCustomerPicker customers={customers} selectedId={customerId} select={id => { setCustomerId(id); onDirty(true); }} help="Search an existing customer. Ask the company to register new customers." />
        {customer && <p className="sp-customer-address">{customer.phone}{customer.address ? ` · ${customer.address}` : ''}</p>}
        <div className="sp-grid">
          <label>Salesperson<input readOnly value={name} /><small className="sp-muted">Automatically assigned from your login</small></label>
          <label>Customer reference (optional)<input maxLength={80} value={reference} onChange={e => { setReference(e.target.value); onDirty(true); }} /></label>
          <label>PO date<input required type="date" value={date} onChange={e => { setDate(e.target.value); onDirty(true); }} /></label>
          <label>Sale type<select value={saleType} onChange={e => { setSaleType(e.target.value); onDirty(true); }}><option value="credit">Credit sale</option><option value="cash">Cash sale</option><option value="mixed">Part cash / credit</option></select></label>
        </div>
      </section>
      <section data-sp-step="2" hidden={step !== 2}>
        <div className="sp-card">
          <div className="sp-row"><div><h2>Order items</h2><p className="sp-muted">Open an article to edit its sizes and colours.</p></div><div className="sp-inline-actions"><button type="button" onClick={() => setOpenArticle(null)}>Collapse all articles</button><button type="button" onClick={() => { const key = ++sequence.current; setDrafts(old => [...old, emptyPortalArticle(key)]); setOpenArticle(key); onDirty(true); }} disabled={drafts.length >= 100}><Plus size={18} /> Add article</button></div></div>
          {drafts.map((draft, index) => {
            const article = articles.find(a => Number(a.id) === draft.articleId);
            const packs = portalPacks(items, draft.articleId), pack = packs.find(p => p.id === draft.packId);
            const packItems = pack?.items || [], availableColours = packColours(packItems), expanded = openArticle === draft.key;
            const packPieces = packItems.reduce((s, i) => s + Number(i.quantity), 0), packTotal = packItems.reduce((s, i) => s + Number(i.quantity) * Number(i.unit_price), 0);
            return <article className="sp-po-article" key={draft.key} data-article-key={draft.key}>
              <button type="button" className="sp-po-article-heading" aria-expanded={expanded} onClick={() => setOpenArticle(expanded ? null : draft.key)}><span>{index + 1}. {article ? `${article.code} — ${article.name}` : 'Choose an article'}<small>{draft.mode === 'badge' ? `${draft.sets || 0} set(s) per colour` : 'Custom sizes and colours'} · {summaries[index].pieces} pieces</small></span><strong>{money(summaries[index].total)}</strong><ChevronDown size={18} /></button>
              <div hidden={!expanded} className="sp-po-article-body">
                <label>Search article<input type="search" list={`sp-articles-${draft.key}`} key={draft.articleId} defaultValue={article?.code || ''} placeholder="Type an article number or name" onChange={e => {
                  const match = articles.find(a => a.code.toLowerCase() === e.target.value.trim().toLowerCase() || `${a.code} — ${a.name}`.toLowerCase() === e.target.value.trim().toLowerCase());
                  if (match) update(draft.key, { ...emptyPortalArticle(draft.key, Number(match.id), items), mode: draft.mode });
                }} /><datalist id={`sp-articles-${draft.key}`}>{articles.map(a => <option key={a.id} value={a.code}>{a.name} · {a.category}</option>)}</datalist></label>
                <label>Article<select required value={draft.articleId || ''} onChange={e => update(draft.key, { ...emptyPortalArticle(draft.key, Number(e.target.value), items), mode: draft.mode })}><option value="">Choose an article</option>{articles.map(a => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}</select></label>
                {article && <>
                  <div className="sp-order-method" role="group" aria-label={`Order method for article ${article.code}`}><button type="button" aria-pressed={draft.mode === 'badge'} onClick={() => update(draft.key, { mode: 'badge' })}>Complete set</button><button type="button" aria-pressed={draft.mode === 'custom'} onClick={() => update(draft.key, { mode: 'custom' })}>Customize sizes & colours</button></div>
                  <label>Size pack<select required value={draft.packId || ''} onChange={e => update(draft.key, { packId: Number(e.target.value), colours: [], quantities: {} })}><option value="">Choose a size pack</option>{packs.map(p => <option key={p.id} value={p.id}>{p.name} · Sizes {p.items.map(i => i.size_label).join(', ')}</option>)}</select></label>
                  {!packs.length && <p className="sp-error">No sizes configured for this article. Ask the company to update its price list.</p>}
                  {draft.mode === 'badge' ? <>
                    <div className="sp-pack-summary">Sizes {packItems.map(i => i.size_label).join(', ') || '—'}<br /><b>{packPieces} pieces / set · {packItems.every(isPriced) ? money(packTotal) : 'Price unavailable'}</b></div>
                    {availableColours.length ? <><b>Colour / variant</b><div className="sp-colour-choices">{availableColours.map(c => <label key={c}><input type="checkbox" checked={draft.colours.includes(c)} onChange={e => update(draft.key, { colours: e.target.checked ? [...draft.colours, c] : draft.colours.filter(value => value !== c) })} />{c}</label>)}</div><p className="sp-muted">The number of sets applies to each selected colour, like the admin PO form.</p></> : packItems.some(i => itemColours(i).length) ? <p className="sp-error">No colour is available across every size. Use Customize to choose sizes and colours individually.</p> : <p className="sp-muted">No colour specified for this size pack.</p>}
                    <label>Number of sets per colour<input required min="1" max="100000" step="1" type="number" inputMode="numeric" value={draft.sets} onChange={e => update(draft.key, { sets: e.target.value })} /></label>
                    <details><summary>View sizes and selling prices</summary>{packItems.map(i => <div className="sp-price" key={i.id}><span>Size {i.size_label} · {Number(i.quantity)} pieces / set</span><strong>{isPriced(i) ? money(Number(i.unit_price)) : 'Price unavailable'}</strong></div>)}</details>
                  </> : <div className="sp-custom-sizes"><p className="sp-muted">Select sizes, then enter pieces for each colour. Prices come from the company price list.</p>{packItems.map(item => {
                    const options = itemColours(item), selected = !!draft.quantities[item.id];
                    return <div className="sp-custom-size" key={item.id}><label className="sp-size-toggle"><input type="checkbox" disabled={!isPriced(item)} checked={selected} onChange={e => {
                      const values = { ...draft.quantities }; if (e.target.checked) values[item.id] = { [options[0] || '']: '1' }; else delete values[item.id]; update(draft.key, { quantities: values });
                    }} /><b>Size {item.size_label}</b><span>{isPriced(item) ? `${money(Number(item.unit_price))} / piece` : 'Price unavailable'}</span></label>
                      {selected && <div className="sp-size-colours">{(options.length ? options : ['']).map(c => {
                        const chosen = Object.prototype.hasOwnProperty.call(draft.quantities[item.id], c);
                        return <div key={c} className="sp-colour-quantity"><label><input type="checkbox" checked={chosen} onChange={e => { const values = { ...draft.quantities[item.id] }; if (e.target.checked) values[c] = '1'; else delete values[c]; update(draft.key, { quantities: { ...draft.quantities, [item.id]: values } }); }} />{c || 'No colour specified'}</label>{chosen && <label>Pieces<input required type="number" inputMode="numeric" min="1" max="100000" step="1" value={draft.quantities[item.id][c]} onChange={e => update(draft.key, { quantities: { ...draft.quantities, [item.id]: { ...draft.quantities[item.id], [c]: e.target.value } } })} /></label>}</div>;
                      })}</div>}
                    </div>;
                  })}</div>}
                </>}
                <div className="sp-row"><b>{summaries[index].pieces} pieces · {money(summaries[index].total)}</b><button type="button" disabled={drafts.length === 1} onClick={() => { setDrafts(old => old.filter(d => d.key !== draft.key)); onDirty(true); }}><Trash2 size={17} /> Remove article</button></div>
              </div>
            </article>;
          })}
          {saleType === 'mixed' && <div className="sp-grid sp-payment-split"><label>Cash payment amount<input required type="number" inputMode="decimal" min="0.01" max={Math.max(0, total - .01)} step="0.01" value={cash} onChange={e => { setCash(e.target.value); onDirty(true); }} /></label><label>Credit balance<input readOnly value={money(Math.max(0, total - Number(cash)))} /></label></div>}
        </div>
      </section>
      {step === 3 && <section className="sp-card"><h2>Ready to create your order?</h2><p className="sp-muted">Check the customer and items below. Use Back to make changes.</p><dl className="sp-review-details"><div><dt>Customer</dt><dd>{customer?.name}</dd></div><div><dt>PO date</dt><dd>{date}</dd></div><div><dt>Salesperson</dt><dd>{name}</dd></div><div><dt>Payment</dt><dd>{saleType === 'mixed' ? `Cash ${money(Number(cash))} · Credit ${money(total - Number(cash))}` : saleType === 'cash' ? 'Cash' : 'Credit'}</dd></div>{reference && <div><dt>Customer reference</dt><dd>{reference}</dd></div>}</dl>{drafts.map((d, index) => { const a = articles.find(a => Number(a.id) === d.articleId); return <div className="sp-price" key={d.key}><div><b>{a?.code} · {a?.name}</b><p>{d.mode === 'badge' ? `${d.sets} set(s) per colour · ${d.colours.join(', ') || 'No colour specified'}` : 'Custom sizes and colours'} · {summaries[index].pieces} pieces</p></div><strong>{money(summaries[index].total)}</strong></div>; })}<p className="sp-muted">Current selling prices are confirmed on submission. The company will process this PO.</p></section>}
    </fieldset>
    <footer className="sp-order-footer"><div><small>Order total · {pieces} pieces</small><strong>{money(total)}</strong></div><div className="sp-inline-actions">{step > 1 && <button disabled={busy} type="button" onClick={() => navigate(step - 1)}><ArrowLeft size={17} /> Back</button>}<button type="submit" disabled={busy} className="sp-primary">{busy ? 'Creating order…' : step === 1 ? 'Next: add items' : step === 2 ? 'Next: review order' : 'Create customer PO'}{step < 3 ? <ChevronRight size={18} /> : <Check size={18} />}</button></div></footer>
  </form>;
}
