import { FormEvent, useEffect, useState } from 'react';
import './sales-portal.css';

type Article = { id: number; code: string; name: string; category: string };
type Item = { id: number; article_id: number; pack_name: string; size_label: string; colours: string | null; unit_price: number; quantity: number; price_available?: boolean | number };
type PoLine = { article_code: string; size_label: string; colour: string; pieces: number; rate: number; line_total: number };
type Po = { id: number; number: string; customer_name: string; customer_po_reference: string; po_date: string; total: number; status: string; lines: PoLine[] };
type Data = { articles: Article[]; items: Item[]; customers: { id: number; code: string; name: string; phone: string; address: string }[]; pos: Po[] };
type DraftLine = { key: number; item: Item; colour: string; quantity: string };
const money = (value: number) => new Intl.NumberFormat('en-LK', { style: 'currency', currency: 'LKR' }).format(Number(value));
const colours = (item: Item) => (item.colours || '').split(/[,;]/).map(c => c.trim()).filter(Boolean);
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

export default function SalesPortal({ api, token, name, onLogout }: { api: string; token: string; name: string; onLogout: () => Promise<void> }) {
  const [data, setData] = useState<Data>({ articles: [], items: [], customers: [], pos: [] });
  const [tab, setTab] = useState<'order' | 'catalogue' | 'history'>('order');
  const [loading, setLoading] = useState(true), [busy, setBusy] = useState(false);
  const [error, setError] = useState(''), [notice, setNotice] = useState('');
  const [search, setSearch] = useState(''), [customerSearch, setCustomerSearch] = useState('');
  const [customer, setCustomer] = useState(''), [reference, setReference] = useState('');
  const [date, setDate] = useState(today), [saleType, setSaleType] = useState('credit'), [cash, setCash] = useState('');
  const [lines, setLines] = useState<DraftLine[]>([]);
  const [articleId, setArticleId] = useState(''), [itemId, setItemId] = useState(''), [colour, setColour] = useState(''), [quantity, setQuantity] = useState('1');
  async function request(path: string, body?: unknown) {
    const response = await fetch(`${api}${path}`, {
      method: body ? 'POST' : 'GET',
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? JSON.stringify(body) : undefined,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Unable to connect. Please try again.');
    return result;
  }
  async function refresh() {
    setLoading(true); setError('');
    try { setData(await request('/sales-portal')); }
    catch (e) { setError((e as Error).message); }
    finally { setLoading(false); }
  }
  useEffect(() => { void refresh(); }, [api, token]);
  useEffect(() => {
    if (!lines.length) return;
    const warn = (event: BeforeUnloadEvent) => { event.preventDefault(); event.returnValue = ''; };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [lines.length]);
  const filtered = data.articles.filter(a => `${a.code} ${a.name} ${a.category}`.toLowerCase().includes(search.toLowerCase()));
  const selectedItem = data.items.find(i => i.id === Number(itemId));
  const selectedArticle = data.articles.find(a => a.id === Number(articleId));
  const total = lines.reduce((sum, l) => sum + Number(l.quantity) * Number(l.item.unit_price), 0);
  function addLine(event: FormEvent) {
    event.preventDefault();
    if (!selectedItem || selectedItem.price_available === false || Number(selectedItem.price_available) === 0 || !Number.isInteger(Number(quantity)) || Number(quantity) < 1) return;
    setLines(previous => [...previous, { key: Date.now(), item: selectedItem, colour, quantity }]);
    setQuantity('1'); setNotice('');
  }
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy || !lines.length) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const po = await request('/sales-portal/customer-pos', {
        customer_id: Number(customer), customer_po_reference: reference, po_date: date,
        sale_type: saleType, cash_amount: saleType === 'mixed' ? Number(cash) : undefined,
        lines: lines.map(l => ({ set_item_id: l.item.id, quantity: Number(l.quantity), colour: l.colour || null })),
      });
      setLines([]); setReference(''); setCash('');
      setNotice(`${po.number} submitted to the company. Total: ${money(po.total)}.`);
      setTab('history'); await refresh();
    } catch (e) { setError((e as Error).message); }
    finally { setBusy(false); }
  }
  return <div className="sales-portal">
    <header className="sp-header"><div><b>AeroSoft360</b><p>Salesperson · {name}</p></div><button type="button" onClick={() => { if (!lines.length || window.confirm('Sign out and discard this unsent PO?')) void onLogout(); }}>Sign out</button></header>
    <main className="sp-main">
      <h1>{tab === 'order' ? 'New customer PO' : tab === 'catalogue' ? 'Articles & selling prices' : 'My customer POs'}</h1>
      <nav className="sp-tabs" aria-label="Salesperson navigation">{([['order', 'Create PO'], ['catalogue', 'Price list'], ['history', 'My POs']] as const).map(([value, label]) => <button type="button" key={value} aria-current={tab === value ? 'page' : undefined} onClick={() => { setTab(value); setSearch(''); }}>{label}</button>)}</nav>
      {error && <div role="alert" className="sp-error">{error}</div>}
      {notice && <div role="status" className="sp-success">{notice}</div>}
      <div className="sp-refresh"><span>{loading ? 'Loading…' : `${data.articles.length} articles available`}</span><button type="button" disabled={loading || busy} onClick={() => void refresh()}>Refresh</button></div>
      {tab === 'order' && <>
        <section className="sp-card"><h2>Add articles</h2>
          <label>Find article<input type="search" placeholder="Article number or name" value={search} onChange={e => setSearch(e.target.value)} /></label>
          <form onSubmit={addLine} className="sp-grid">
            <label>Article<select required value={articleId} onChange={e => { setArticleId(e.target.value); setItemId(''); setColour(''); }}><option value="">Choose article</option>{filtered.map(a => <option key={a.id} value={a.id}>{a.code} — {a.name}</option>)}</select></label>
            <label>Size / price list pack<select required value={itemId} onChange={e => { setItemId(e.target.value); setColour(''); }}><option value="">Choose size</option>{data.items.filter(i => i.article_id === Number(articleId)).map(i => <option key={i.id} value={i.id} disabled={i.price_available === false || Number(i.price_available) === 0}>{i.size_label} · {i.pack_name} · {i.price_available === false || Number(i.price_available) === 0 ? 'Price unavailable' : money(i.unit_price)}</option>)}</select></label>
            <label>Colour<select value={colour} required={!!selectedItem && colours(selectedItem).length > 0} onChange={e => setColour(e.target.value)}><option value="">{selectedItem && colours(selectedItem).length ? 'Choose colour' : 'No colour configured'}</option>{selectedItem && colours(selectedItem).map(c => <option key={c}>{c}</option>)}</select></label>
            <label>Pieces<input type="number" inputMode="numeric" min="1" max="100000" step="1" required value={quantity} onChange={e => setQuantity(e.target.value)} /></label>
            <button className="sp-primary" disabled={loading || !selectedItem || lines.length >= 100} type="submit">Add to PO{selectedArticle ? ` · ${selectedArticle.code}` : ''}</button>
          </form>
        </section>
        <form onSubmit={submit}>
          <section className="sp-card"><h2>Customer details</h2>
            <label>Find customer<input type="search" placeholder="Name, code or phone" value={customerSearch} onChange={e => setCustomerSearch(e.target.value)} /></label>
            <label>Customer<select required value={customer} onChange={e => setCustomer(e.target.value)}><option value="">Choose customer</option>{data.customers.filter(c => String(c.id) === customer || `${c.name} ${c.code} ${c.phone || ''}`.toLowerCase().includes(customerSearch.toLowerCase())).map(c => <option key={c.id} value={c.id}>{c.code} — {c.name}{c.phone ? ` · ${c.phone}` : ''}</option>)}</select></label>
            <p className="sp-muted">For a new customer, ask the company to register them first.</p>
            <div className="sp-grid"><label>Customer PO reference<input maxLength={80} value={reference} onChange={e => setReference(e.target.value)} /></label><label>PO date<input required type="date" value={date} onChange={e => setDate(e.target.value)} /></label>
              <label>Payment terms<select value={saleType} onChange={e => setSaleType(e.target.value)}><option value="credit">Credit</option><option value="cash">Cash</option><option value="mixed">Part cash / credit</option></select></label>
              {saleType === 'mixed' && <label>Cash amount<input required type="number" inputMode="decimal" min="0.01" step="0.01" max={Math.max(0, total - 0.01)} value={cash} onChange={e => setCash(e.target.value)} /></label>}
            </div>
          </section>
          <section className="sp-card"><h2>Review PO · {lines.length} lines</h2>
            {!lines.length && <p>Add an article and size to start your PO.</p>}
            {lines.map(line => { const a = data.articles.find(a => a.id === line.item.article_id); return <div className="sp-line" key={line.key}>
              <b>{a?.code} · {a?.name}</b><p>Size {line.item.size_label}{line.colour ? ` · ${line.colour}` : ''} · {line.item.pack_name}</p>
              <p>{money(line.item.unit_price)} per piece</p><label>Pieces<input type="number" inputMode="numeric" min="1" max="100000" step="1" required value={line.quantity} onChange={e => setLines(old => old.map(l => l.key === line.key ? { ...l, quantity: e.target.value } : l))} /></label>
              <div className="sp-row"><strong>{money(Number(line.quantity) * line.item.unit_price)}</strong><button type="button" onClick={() => setLines(old => old.filter(l => l.key !== line.key))}>Remove</button></div>
            </div>; })}
            <div className="sp-total"><span>Total</span><strong>{money(total)}</strong></div>
            <p className="sp-muted">Submitting sends the PO to the company for processing. Selling prices are confirmed when submitted.</p>
            <button className="sp-primary sp-submit" type="submit" disabled={busy || loading || !lines.length}>{busy ? 'Submitting…' : 'Submit customer PO'}</button>
          </section>
        </form>
      </>}
      {tab === 'catalogue' && <><label>Search articles<input type="search" value={search} placeholder="Article number, name or category" onChange={e => setSearch(e.target.value)} /></label>
        {!loading && !filtered.length && <p>No matching articles.</p>}
        {filtered.map(a => <section className="sp-card" key={a.id}><h2>{a.code} · {a.name}</h2><p className="sp-muted">{a.category}</p>
          {data.items.filter(i => i.article_id === a.id).map(i => <div className="sp-price" key={i.id}><div><b>Size {i.size_label}</b><p>{i.pack_name} · {i.colours || 'No colour configured'}</p><small>{Number(i.quantity)} pieces per pack size</small></div><strong>{i.price_available === false || Number(i.price_available) === 0 ? 'Price unavailable' : money(i.unit_price)}</strong></div>)}
          <button type="button" onClick={() => { setArticleId(String(a.id)); setItemId(''); setColour(''); setSearch(''); setTab('order'); window.scrollTo(0, 0); }}>Create PO with this article</button>
        </section>)}
      </>}
      {tab === 'history' && <>{!loading && !data.pos.length && <section className="sp-card">Your submitted POs will appear here.</section>}{data.pos.map(po => <section className="sp-card" key={po.id}><div className="sp-row"><h2>{po.number}</h2><span>{po.status === 'draft' ? 'Awaiting company processing' : po.status.replace(/_/g, ' ')}</span></div><b>{po.customer_name}</b><p>{po.po_date}{po.customer_po_reference ? ` · ${po.customer_po_reference}` : ''}</p><strong>{money(po.total)}</strong><details><summary>View {po.lines.length} order lines</summary>{po.lines.map((l, n) => <div className="sp-price" key={n}><div><b>{l.article_code} · {l.size_label}</b><p>{l.colour} · {Number(l.pieces)} pieces × {money(l.rate)}</p></div><strong>{money(l.line_total)}</strong></div>)}</details></section>)}</>}
    </main>
  </div>;
}
