import { FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { BarcodeDetails, LabelSettings, exportLabels, labelCanvas, printLabels } from "./barcode-label";
import "./simple-barcode.css";
import CameraBarcodeScanner from './CameraBarcodeScanner';
import { requestError } from './request-error';

type Candidate = { article_id: number; colour: string; size: string; price_conflict: boolean };
type Article = { id: number; code: string; name: string; category: string; status: string };
type Catalogue = { unlocked: boolean; registration?: {expected:number;registered:number;ready:boolean}; articles: Article[]; candidates: Candidate[]; variant_labels: {id:number;article_code:string;size:string;colour:string;value:string}[]; article_barcodes: { id: number; article_code: string; article_key: string; value: string; audience?: string }[]; article_colour_barcodes: {id:number;article_key:string;colour:string;colour_key:string;value:string}[] };
const empty: Catalogue = { unlocked: false, articles: [], candidates: [], variant_labels: [], article_barcodes: [], article_colour_barcodes: [] };
const normalized = (value: string) => value.trim().replace(/\s+/g, " ").toUpperCase();

export default function SimpleBarcodePage({ api, token, permissions, onLogout }: {
  api: string; token: string; permissions: string[]; onLogout?: () => void;
}) {
  const [catalogue, setCatalogue] = useState<Catalogue>(empty);
  const [password, setPassword] = useState("");
  const [article, setArticle] = useState("");
  const [type, setType] = useState("");
  const [colour, setColour] = useState("");
  const [size, setSize] = useState("");
  const [audience, setAudience] = useState("");
  const [articleName, setArticleName] = useState("");
  const [addNew, setAddNew] = useState(false);
  const [result, setResult] = useState<BarcodeDetails | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [quantity, setQuantity] = useState(1);
  const [settings, setSettings] = useState<LabelSettings>({ width: 80, height: 35, show_price: false });
  const [scan, setScan] = useState("");
  const [scanned, setScanned] = useState<BarcodeDetails | null>(null);
  const request = useCallback(async (path: string, body?: unknown) => {
    const response = await fetch(`${api}/barcode${path}`, {
      method: body ? "POST" : "GET",
      headers: { Authorization: `Bearer ${token}`, Accept: "application/json", ...(body ? { "Content-Type": "application/json" } : {}) },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const json = await response.json().catch(() => ({}));
    if (response.status === 423) { setCatalogue(empty); setResult(null); }
    if (!response.ok) throw new Error(requestError(json, response.status));
    return json;
  }, [api, token]);
  useEffect(() => { request("").then(data => setCatalogue({ ...empty, ...data })).catch(e => setError(e.message)); }, [request]);
  const run = async (work: () => Promise<void>) => {
    setBusy(true); setError("");
    try { await work(); } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
  };
  const lookup = (value: string) => { setScan(value); setScanned(null); return run(async () => setScanned(await request(`/scan?value=${encodeURIComponent(value.trim())}`))); };
  const selectedArticle = catalogue.articles.find(a => normalized(a.code) === normalized(article));
  const variantLabels=catalogue.variant_labels.filter(v=>normalized(v.article_code)===normalized(article));
  const colours = [...new Set([...variantLabels.map(v=>v.colour),...catalogue.candidates.filter(c => !selectedArticle || Number(c.article_id) === Number(selectedArticle.id)).map(c => c.colour)].filter(Boolean))].sort();
  const types = [...new Set(catalogue.articles.filter(a => a.status === "active").map(a => a.category).filter(Boolean))].sort();
  const sizes = [...new Set([...variantLabels.filter(v=>normalized(v.colour)===normalized(colour)).map(v=>v.size),...catalogue.candidates.filter(c => !selectedArticle || (Number(c.article_id) === Number(selectedArticle.id) && normalized(c.colour) === normalized(colour))).map(c => c.size)].filter(Boolean))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
  const registeredCombination=variantLabels.some(v=>normalized(v.size)===normalized(size)&&normalized(v.colour)===normalized(colour));
  const existingCombination = registeredCombination || (selectedArticle && catalogue.candidates.some(c => Number(c.article_id) === Number(selectedArticle.id) && normalized(c.colour) === normalized(colour) && normalized(c.size) === normalized(size)));
  const needsAddition = !registeredCombination && !!article.trim() && (!selectedArticle || (!!colour.trim() && !!size.trim() && !existingCombination));
  const changed = () => { setResult(null); setAddNew(false); };
  const generate = (event: FormEvent) => {
    event.preventDefault(); setResult(null);
    run(async () => {
      const product = await request("/save-generate", { variant_labels: true, article_code: selectedArticle?.code || article.trim(), article_name: articleName.trim() || undefined, category: type.trim() || undefined, colour, size, add_new: addNew, ...(audience.trim() ? { audience: audience.trim() } : {}) });
      setSettings(s => ({ ...s, show_price: false }));
      setResult(product);
      setCatalogue({ ...empty, ...await request("") });
      setAddNew(false);
    });
  };
  const output = (type: "print" | "pdf") => {
    const popup = type === "print" ? window.open("", "_blank") : null;
    if (type === "print" && !popup) { setError("Allow popups to print your barcode."); return; }
    if (popup) popup.opener = null;
    run(async () => {
      try {
        if (!result) throw new Error("Generate a barcode first.");
        labelCanvas(result, settings);
        const job = result.variant_label_barcode_id
          ? await request('/variant-print-jobs', { request_key: crypto.randomUUID(), output: type, ...settings, variant_label_barcode_id: result.variant_label_barcode_id, quantity })
          : result.article_colour_barcode_id
          ? await request("/article-print-jobs", { request_key: crypto.randomUUID(), output: type, ...settings, article_colour_barcode_id: result.article_colour_barcode_id, quantity })
          : result.article_barcode_id
          ? await request("/article-print-jobs", { request_key: crypto.randomUUID(), output: type, ...settings, article_barcode_id: result.article_barcode_id, quantity })
          : await request("/print-jobs", { request_key: crypto.randomUUID(), output: type, ...settings, items: [{ barcode_id: result.barcode_id, quantity }] });
        if (type === "pdf") await exportLabels(job.items, settings);
        else await printLabels(popup!, job.items, settings);
      } catch (e) { popup?.close(); throw e; }
    });
  };
  return <main className="simple-barcode">
    <header className="simple-barcode-header"><a href="/barcode" aria-label="AeroSoft barcode generator">AeroSoft<span>Barcode generator</span></a>{onLogout && <button className="simple-link" onClick={onLogout}>Sign out</button>}</header>
    <div className={`simple-barcode-body${result ? " simple-has-result" : ""}`}><section className="simple-barcode-panel">
      <div className="simple-generator-content">
      <h1>Generate a barcode</h1><p>Choose your type, article, colour and size.</p>
      {error && <div className="simple-barcode-error" role="alert">{error}</div>}
      {!catalogue.unlocked ? <>
        {permissions.includes("admin.manage") ? <form onSubmit={e => { e.preventDefault(); run(async () => { await request("/unlock", { password }); setPassword(""); setCatalogue({ ...empty, ...await request("") }); }); }}>
          <label>Admin password<input type="password" required autoComplete="current-password" value={password} onChange={e => setPassword(e.target.value)} autoFocus/></label>
          <button className="simple-primary" disabled={busy}>{busy ? "Opening…" : "Continue"}</button>
        </form> : <p>Please sign in with your administrator account to generate barcodes.</p>}
      </> : <>
      {catalogue.registration && <section className="simple-registration" role="status"><b>{catalogue.registration.registered.toLocaleString()} / {catalogue.registration.expected.toLocaleString()} supplied barcodes registered</b>{!catalogue.registration.ready && <><p>Register the supplied labels before generating and scanning them on this installation.</p><button type="button" disabled={busy} onClick={() => run(async () => { await request('/register-labels', {}); setCatalogue({ ...empty, ...await request('') }); })}>{busy ? 'Registering…' : 'Register all supplied barcodes'}</button></>}</section>}
      <form className="simple-generator-form" onSubmit={generate}>
        <label className="simple-field-wide">Type <span className="simple-optional">Required for a new article</span><input list="barcode-type-options" placeholder="Search or type a new type" value={type} maxLength={80} required={!!article.trim() && !selectedArticle} onChange={e => { setType(e.target.value); changed(); }}/><datalist id="barcode-type-options">{types.map(t => <option key={t} value={t}/>)}</datalist></label>
        <label className="simple-field-wide">1. Article<input list="barcode-article-options" required placeholder="Search article number or name, or type a new number" value={article} maxLength={30} onChange={e => { const value=e.target.value; const match=catalogue.articles.find(a => normalized(a.code) === normalized(value)); setArticle(value); if(match)setType(match.category); setColour(""); setSize(""); setAudience(""); setArticleName(""); changed(); }}/><datalist id="barcode-article-options">{catalogue.articles.filter(a => a.status === "active" && (!type || normalized(a.category).includes(normalized(type)))).map(a => <option key={a.id} value={a.code}>{a.name} · {a.category}</option>)}</datalist>{selectedArticle && <small>{selectedArticle.name}</small>}</label>
        {!!article.trim() && !selectedArticle && <label className="simple-field-wide">New article name <span className="simple-optional">Optional</span><input value={articleName} maxLength={160} placeholder="Uses the article number if left blank" onChange={e => { setArticleName(e.target.value); changed(); }}/></label>}
        <>
        <label>2. Colour<input list="barcode-colour-options" required disabled={!article.trim()} value={colour} maxLength={80} placeholder="Search or type colour" onChange={e => { setColour(e.target.value); setSize(""); changed(); }}/><datalist id="barcode-colour-options">{colours.map(c => <option key={c} value={c}/>)}</datalist></label>
        <label>3. Size<input list="barcode-size-options" required disabled={!colour.trim()} value={size} maxLength={30} placeholder="Search or type size" onChange={e => { setSize(e.target.value); changed(); }}/><datalist id="barcode-size-options">{sizes.map(s => <option key={s} value={s}/>)}</datalist></label>
        <label className="simple-field-wide">Boys / girls <span className="simple-optional">Optional</span><input list="barcode-audience-options" value={audience} maxLength={20} placeholder="Select or type" onChange={e => { setAudience(e.target.value); changed(); }}/><datalist id="barcode-audience-options">{["boys","girls","men","women","unisex"].map(a => <option key={a} value={a}/>)}</datalist></label>
        </>
        {needsAddition && <label className="simple-checkbox simple-field-wide simple-add-new"><input type="checkbox" checked={addNew} onChange={e => setAddNew(e.target.checked)}/> Add {selectedArticle ? "this new colour / size combination" : "this new article and combination"} to the ERP when generating</label>}
        <button className="simple-primary simple-field-wide" disabled={busy || catalogue.registration?.ready === false || !article.trim() || !colour.trim() || !size.trim() || (needsAddition && !addNew)}>{busy ? "Please wait…" : "Generate barcode"}</button>
      </form></>}
      </div>
      {result && <section className="simple-barcode-result" aria-label="Generated barcode">
        <h2>Your barcode is ready</h2><BarcodePreview product={result} settings={settings}/>
        <p className="simple-barcode-value">{result.value}</p>{result.audience && <p className="simple-audience">{result.audience}</p>}
        <div className="simple-output"><button disabled={busy} onClick={() => output("print")}>Print</button><button disabled={busy} onClick={() => output("pdf")}>Download PDF</button></div>
        <details><summary>Print options</summary><div className="simple-print-options"><label>Quantity<input type="number" min={1} max={1000} value={quantity} onChange={e => setQuantity(Number(e.target.value))}/></label><label>Width (mm)<input type="number" min={30} max={210} value={settings.width} onChange={e => setSettings(s => ({ ...s, width: Number(e.target.value) }))}/></label><label>Height (mm)<input type="number" min={25} max={297} value={settings.height} onChange={e => setSettings(s => ({ ...s, height: Number(e.target.value) }))}/></label></div></details>
      </section>}
    </section>
    <details className="simple-scan"><summary>Scan a barcode — product details</summary><form onSubmit={e => { e.preventDefault(); void lookup(scan); }}><label>Barcode<input required placeholder="Scan or enter barcode" value={scan} onChange={e => {setScan(e.target.value);setScanned(null);}} maxLength={160}/></label><button disabled={busy}>View product details</button></form><CameraBarcodeScanner disabled={busy} onScan={value => {void lookup(value);}}/>{scanned && <article className="simple-scanned" aria-live="polite"><h2>Article {scanned.article_number}</h2><p>{scanned.name}</p><dl><div><dt>Size</dt><dd>{scanned.size || 'All sizes'}</dd></div><div><dt>Colour</dt><dd>{scanned.colour || 'All colours'}</dd></div><div><dt>Gender / group</dt><dd>{scanned.audience || 'Not specified'}</dd></div><div><dt>Type</dt><dd>{scanned.category || 'Not configured'}</dd></div><div><dt>Total article stock</dt><dd>{Number(scanned.stock_quantity || 0).toLocaleString()} pcs</dd></div></dl><small>Barcode: {scanned.value}</small>{scanned.article_status === 'missing' && <p>Registered label. Receive this article through Update Stock by Barcode to add it to inventory.</p>}</article>}</details>
    </div>
  </main>;
}

function BarcodePreview({ product, settings }: { product: BarcodeDetails; settings: LabelSettings }) {
  const host = useRef<HTMLDivElement>(null);
  const [error, setError] = useState("");
  useEffect(() => {
    setError("");
    try { host.current?.replaceChildren(labelCanvas(product, settings)); }
    catch (e) { host.current?.replaceChildren(); setError((e as Error).message); }
  }, [product, settings]);
  return <>{error && <p className="simple-barcode-error" role="alert">{error}</p>}<div className="simple-label-preview" ref={host}/></>;
}
