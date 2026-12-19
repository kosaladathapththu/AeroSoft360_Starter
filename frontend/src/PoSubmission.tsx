import { FormEvent, useEffect, useRef, useState } from 'react';
import './po-submission.css';

export type PoSubmissionInfo = {
  submission_source?: string; submission_source_label?: string; submitted_by?: string | null; submitted_at?: string | null;
  acceptance_status?: string; acceptance_label?: string; acceptance_reason?: string | null; reviewed_by?: string | null; reviewed_at?: string | null;
};
const stamp = (date?: string | null) => date ? date.replace('T', ' ').slice(0, 19) : '';
export function PoSource({ po }: { po: PoSubmissionInfo }) {
  return <div className="po-submission-source"><b>{po.submission_source_label || 'Earlier record · source not recorded'}</b>{po.submitted_by && <span>Submitted by {po.submitted_by}</span>}{po.submitted_at && <small>{stamp(po.submitted_at)}</small>}</div>;
}
export function PoAcceptance({ po }: { po: PoSubmissionInfo }) {
  const decision = po.acceptance_status || 'not_required';
  return <div className="po-acceptance-info"><span className={`po-decision-badge po-decision-${decision}`}>{po.acceptance_label || 'No acceptance required'}</span>{po.acceptance_reason && <p>{po.acceptance_reason}</p>}{po.reviewed_by && <small>{decision === 'pending' ? 'Updated' : 'Decision'} by {po.reviewed_by}{po.reviewed_at ? ` · ${stamp(po.reviewed_at)}` : ''}</small>}</div>;
}
export default function PoDecisionModal({ po, decision, close, save }: {
  po: any; decision: 'accepted' | 'rejected'; close: () => void; save: (body: unknown) => Promise<void>;
}) {
  const [reason, setReason] = useState(''), [busy, setBusy] = useState(false), [error, setError] = useState('');
  const focus = useRef<HTMLHeadingElement>(null);
  useEffect(() => { focus.current?.focus(); }, []);
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy) return;
    setBusy(true); setError('');
    try { await save({ decision, expected_status: po.acceptance_status, reason: reason.trim() }); close(); }
    catch (e) { setError((e as Error).message); }
    finally { setBusy(false); }
  }
  return <div className="backdrop"><form className="modal po-decision-modal" onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="po-decision-heading">
    <div className="popup-header"><h2 id="po-decision-heading" tabIndex={-1} ref={focus}>{decision === 'accepted' ? 'Accept' : 'Reject'} {po.number}</h2><p>{po.customer_name} · {po.rep_name}</p></div>
    <div className="popup-body"><PoSource po={po} /><PoAcceptance po={po} />
      <p>{decision === 'accepted' ? 'Accept this request for company processing. Creating a sales order and invoice remains a separate step.' : 'The salesperson will see the rejection and your reason. This PO will be blocked from sales order creation and invoicing.'}</p>
      <div className="po-decision-lines"><table><thead><tr><th>Article / size</th><th>Colour</th><th>Pieces</th><th>Value (LKR)</th></tr></thead><tbody>{(po.lines || []).map((line: any, index: number) => <tr key={line.id || index}><td>{line.article_code} · {line.size_label || line.set_name || 'Set'}</td><td>{line.colour || '—'}</td><td>{Number(line.pieces)}</td><td>{Number(line.line_total).toLocaleString('en-LK', { minimumFractionDigits: 2 })}</td></tr>)}</tbody></table></div>
      <p><b>PO total: LKR {Number(po.total).toLocaleString('en-LK', { minimumFractionDigits: 2 })}</b></p>
      <label>{decision === 'rejected' ? 'Rejection reason (required)' : 'Acceptance note (optional)'}<textarea required={decision === 'rejected'} maxLength={1000} rows={3} disabled={busy} value={reason} onChange={e => setReason(e.target.value)} /></label>
      {error && <div role="alert" className="error">{error}</div>}
    </div><div className="popup-footer"><div className="actions"><button type="button" disabled={busy} onClick={close}>Cancel</button><button className={decision === 'accepted' ? 'primary' : 'po-reject-action'} disabled={busy || (decision === 'rejected' && !reason.trim())}>{busy ? 'Saving decision…' : decision === 'accepted' ? 'Confirm acceptance' : 'Confirm rejection'}</button></div></div>
  </form></div>;
}
