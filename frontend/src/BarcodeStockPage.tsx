import { FormEvent, useRef, useState } from 'react';
import CameraBarcodeScanner from './CameraBarcodeScanner';

type Result = { product: { article_number: string; name: string; colour: string; size: string }; new_inventory_article?: boolean; balances: { key: string; label: string; quantity: number }[] };

export default function BarcodeStockPage({ api, token, canManage }: { api: string; token: string; canManage: boolean }) {
  const scanner = useRef<HTMLInputElement>(null);
  const pieces = useRef<HTMLInputElement>(null);
  const pending = useRef(false);
  const [value, setValue] = useState('');
  const [result, setResult] = useState<Result | null>(null);
  const [key, setKey] = useState('');
  const [quantity, setQuantity] = useState('');
  const [requestId, setRequestId] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  async function request(path: string, body?: object) {
    const response = await fetch(`${api}/inventory/barcode${path}`, { method: body ? 'POST' : 'GET', headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) }, ...(body ? { body: JSON.stringify(body) } : {}) });
    const data = await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Unable to update stock.');
    return data;
  }
  async function lookup(scanned: string) {
    if (pending.current || !scanned.trim()) return;
    setValue(scanned);
    pending.current = true; setBusy(true); setError(''); setMessage(''); setResult(null);
    try {
      const data: Result = await request(`?value=${encodeURIComponent(scanned.trim())}`);
      setResult(data); setKey(data.balances.length === 1 ? data.balances[0].key : ''); setQuantity(''); setRequestId(crypto.randomUUID());
      if (!matchMedia('(pointer: coarse)').matches) requestAnimationFrame(() => pieces.current?.focus());
    } catch (e) { setError((e as Error).message); }
    finally { pending.current = false; setBusy(false); }
  }
  function scan(e: FormEvent) { e.preventDefault(); void lookup(value); }
  async function save(e: FormEvent) {
    e.preventDefault();
    if (pending.current || !result) return;
    pending.current = true; setBusy(true); setError(''); setMessage('');
    try {
      const data = await request('', { value: value.trim(), balance_key: key, quantity: Number(quantity), request_id: requestId });
      const balance = data.balances.find((b: { key: string }) => b.key === key);
      setMessage(`${data.message} Article ${result.product.article_number}: ${balance?.label}, now ${balance?.quantity} pcs.`);
      setResult(null); setValue(''); setQuantity(''); scanner.current?.focus();
    } catch (e) { setError((e as Error).message); }
    finally { pending.current = false; setBusy(false); }
  }
  const balance = result?.balances.find(b => b.key === key);
  return <div className="barcode-stock-page" style={{ maxWidth: 760, margin: '0 auto' }}>
    <div className="heading"><div><h1>Update Stock by Barcode</h1><p>Scan a printed barcode, enter the pieces received, then add them to inventory.</p></div></div>
    <div className="panel" style={{ padding: 24 }}>
      <p>Scan using your phone camera or a USB/Bluetooth reader, or enter an article number.</p>
      {!canManage ? <p role="alert">Stock management permission is required to use this option.</p> : <>
        {error && <p role="alert" style={{ color: '#b42318' }}>{error}</p>}
        {message && <p role="status" style={{ color: '#237347' }}>{message}</p>}
        <form onSubmit={scan}><label>Scan barcode<input ref={scanner} autoComplete="off" value={value} disabled={busy} onChange={e => { setValue(e.target.value); setResult(null); setMessage(''); setError(''); }} placeholder="Scan label or enter article number" required maxLength={160} /></label><button disabled={busy || !value.trim()} type="submit">{busy ? 'Please wait…' : 'Find product'}</button></form>
        <CameraBarcodeScanner disabled={busy} onScan={scanned => { void lookup(scanned); }} />
        {result && <form onSubmit={save} style={{ marginTop: 24 }}>
          <h2>Article {result.product.article_number}</h2><p>{result.product.name}{result.product.colour && ` · ${result.product.colour}`}{result.product.size && ` · Size ${result.product.size}`}</p>
          {result.new_inventory_article && <p>This registered article is new to inventory. Saving will add its article record and the received pieces. Configure selling prices in Pricing List before selling it.</p>}
          {balance && <p>Total article stock: <strong>{balance.quantity} pcs</strong></p>}
          <label>Pieces to add<input ref={pieces} type="number" min="1" max="1000000" step="1" required disabled={busy} value={quantity} onChange={e => { setQuantity(e.target.value); setRequestId(crypto.randomUUID()); }} /></label>
          {balance && Number(quantity) > 0 && <p>After addition: <strong>{balance.quantity + Number(quantity)} pcs</strong></p>}
          <button type="submit" disabled={busy || !key || !quantity}>Add pieces to stock</button>
          <p>This adds pieces to the article total across all sizes and colours. Scanning alone does not change inventory.</p>
        </form>}
      </>}
    </div>
  </div>;
}
