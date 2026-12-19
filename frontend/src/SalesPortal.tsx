import { useEffect, useState } from 'react';
import SalesPoEntry from './SalesPoEntry';
import { PoSource, PoAcceptance } from './PoSubmission';
import type { PoSubmissionInfo } from './PoSubmission';
import type { PortalArticle, PortalItem, PortalCustomer } from './sales-po-draft';
import './sales-portal.css';

type Article = PortalArticle;
type Item = PortalItem;
type PoLine = { article_code: string; size_label: string; colour: string; pieces: number; rate: number; line_total: number };
type Po = PoSubmissionInfo & { id: number; number: string; customer_name: string; customer_po_reference: string; po_date: string; total: number; status: string; lines: PoLine[] };
type Data = { articles: Article[]; items: Item[]; customers: PortalCustomer[]; pos: Po[] };
const money = (value: number) => new Intl.NumberFormat('en-LK', { style: 'currency', currency: 'LKR' }).format(Number(value));

export default function SalesPortal({ api, token, name, onLogout }: { api: string; token: string; name: string; onLogout: () => Promise<void> }) {
  const [data, setData] = useState<Data>({ articles: [], items: [], customers: [], pos: [] });
  const [tab, setTab] = useState<'order' | 'catalogue' | 'history'>('order');
  const [loading, setLoading] = useState(true), [busy, setBusy] = useState(false);
  const [error, setError] = useState(''), [notice, setNotice] = useState('');
  const [search, setSearch] = useState('');
  const [dirty, setDirty] = useState(false), [ready, setReady] = useState(false);
  const [initialArticleId, setInitialArticleId] = useState(0), [entryVersion, setEntryVersion] = useState(0);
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
    try { setData(await request('/sales-portal')); setReady(true); }
    catch (e) { setError((e as Error).message); }
    finally { setLoading(false); }
  }
  useEffect(() => { void refresh(); }, [api, token]);
  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => { event.preventDefault(); event.returnValue = ''; };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);
  const filtered = data.articles.filter(a => `${a.code} ${a.name} ${a.category}`.toLowerCase().includes(search.toLowerCase()));
  async function submitOrder(body: unknown) {
    if (busy) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const po = await request('/sales-portal/customer-pos', body);
      setDirty(false); setInitialArticleId(0); setEntryVersion(v => v + 1);
      setNotice(`${po.number} submitted to the company. Total: ${money(po.total)}.`);
      setTab('history'); await refresh();
    } finally { setBusy(false); }
  }
  return <div className="sales-portal">
    <header className="sp-header"><div><b>AeroSoft360</b><p>Salesperson · {name}</p></div><button type="button" onClick={() => { if (!dirty || window.confirm('Sign out and discard this unsent PO?')) void onLogout(); }}>Sign out</button></header>
    <main className="sp-main">
      <h1>{tab === 'order' ? 'New customer PO' : tab === 'catalogue' ? 'Articles & selling prices' : 'My customer POs'}</h1>
      <nav className="sp-tabs" aria-label="Salesperson navigation">{([['order', 'Create PO'], ['catalogue', 'Price list'], ['history', 'My POs']] as const).map(([value, label]) => <button type="button" key={value} aria-current={tab === value ? 'page' : undefined} onClick={() => { setTab(value); setSearch(''); }}>{label}</button>)}</nav>
      {error && <div role="alert" className="sp-error">{error}</div>}
      {notice && <div role="status" className="sp-success">{notice}</div>}
      <div className="sp-refresh"><span>{loading ? 'Loading…' : `${data.articles.length} articles available`}</span><button type="button" disabled={loading || busy} onClick={() => void refresh()}>Refresh</button></div>
      <div hidden={tab !== 'order'}>{ready && <SalesPoEntry key={entryVersion} articles={data.articles} items={data.items} customers={data.customers} name={name} initialArticleId={initialArticleId} busy={busy || loading} submitOrder={submitOrder} onDirty={setDirty} />}</div>
      {tab === 'catalogue' && <><label>Search articles<input type="search" value={search} placeholder="Article number, name or category" onChange={e => setSearch(e.target.value)} /></label>
        {!loading && !filtered.length && <p>No matching articles.</p>}
        {filtered.map(a => <section className="sp-card" key={a.id}><h2>{a.code} · {a.name}</h2><p className="sp-muted">{a.category}</p>
          {data.items.filter(i => i.article_id === a.id).map(i => <div className="sp-price" key={i.id}><div><b>Size {i.size_label}</b><p>{i.pack_name} · {i.colours || 'No colour configured'}</p><small>{Number(i.quantity)} pieces per pack size</small></div><strong>{i.price_available === false || Number(i.price_available) === 0 ? 'Price unavailable' : money(i.unit_price)}</strong></div>)}
          <button type="button" onClick={() => { if (dirty && !window.confirm('Replace the unsent PO with a new PO for this article?')) return; setInitialArticleId(Number(a.id)); setEntryVersion(v => v + 1); setDirty(true); setSearch(''); setTab('order'); window.scrollTo(0, 0); }}>Create PO with this article</button>
        </section>)}
      </>}
      {tab === 'history' && <>{!loading && !data.pos.length && <section className="sp-card">Your submitted POs will appear here.</section>}{data.pos.map(po => <section className="sp-card" key={po.id}><div className="sp-row"><h2>{po.number}</h2><span>Progress: {po.status === 'draft' ? 'Not converted to sales order' : po.status.replace(/_/g, ' ')}</span></div><PoAcceptance po={po} /><b>{po.customer_name}</b><PoSource po={po} /><p>{po.po_date}{po.customer_po_reference ? ` · ${po.customer_po_reference}` : ''}</p><strong>{money(po.total)}</strong><details><summary>View {po.lines.length} order lines</summary>{po.lines.map((l, n) => <div className="sp-price" key={n}><div><b>{l.article_code} · {l.size_label}</b><p>{l.colour} · {Number(l.pieces)} pieces × {money(l.rate)}</p></div><strong>{money(l.line_total)}</strong></div>)}</details></section>)}</>}
    </main>
  </div>;
}
