import type { BarcodeDetails } from './barcode-label';

export default function BarcodeScanDetails({ product }: {product: BarcodeDetails}) {
  const specific=!!(product.size || product.colour);
  return <article className="simple-scanned" aria-live="polite">
    <h2>Article {product.article_number}</h2><p>{product.name}</p>
    <p><strong>{specific?'Scanned piece / variant':'Master article overview'}</strong></p>
    <dl>
      {specific && <><div><dt>Scanned size</dt><dd>{product.size || 'All sizes'}</dd></div><div><dt>Scanned colour</dt><dd>{product.colour || 'All colours'}</dd></div></>}
      <div><dt>Gender / group</dt><dd>{product.audience || product.available_groups?.join(', ') || 'Not specified'}</dd></div>
      <div><dt>Type</dt><dd>{product.category || 'Not configured'}</dd></div>
      <div><dt>Total article stock</dt><dd>{Number(product.stock_quantity || 0).toLocaleString()} pcs</dd></div>
      <div><dt>Available sizes</dt><dd>{product.available_sizes?.join(', ') || 'Not configured'}</dd></div>
      <div><dt>Available colours</dt><dd>{product.available_colours?.join(', ') || 'Not configured'}</dd></div>
    </dl>
    <p className="barcode-stock-note">{product.stock_note}</p>
    {!!product.stock_balances?.length && <><h3>Recorded stock quantities</h3><div className="barcode-details-table"><table><thead><tr><th>Size</th><th>Colour</th><th>Pieces</th></tr></thead><tbody>{product.stock_balances.map((row,index)=><tr key={index}><td>{row.size || 'All sizes'}</td><td>{row.colour || 'All colours'}</td><td>{row.quantity.toLocaleString()}</td></tr>)}</tbody></table></div></>}
    {!!product.available_variants?.length && <details className="barcode-available-variants" open><summary>Recorded size / colour combinations ({product.available_variants.length})</summary><div className="barcode-details-table"><table><thead><tr><th>Size</th><th>Colour</th></tr></thead><tbody>{product.available_variants.map(row=><tr key={`${row.size}:${row.colour}`} className={specific && (!product.size || row.size===product.size) && (!product.colour || row.colour===product.colour)?'barcode-matched-variant':''}><td>{row.size}</td><td>{row.colour}</td></tr>)}</tbody></table></div></details>}
    <small>Barcode: {product.value}</small>
    {product.article_status==='missing' && <p>Registered labels found. Receive this article through Update Stock by Barcode to add it to inventory.</p>}
  </article>;
}
