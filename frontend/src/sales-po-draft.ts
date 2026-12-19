export type PortalArticle = { id: number; code: string; name: string; category: string };
export type PortalItem = { id: number; set_template_id: number; article_id: number; pack_name: string; size_label: string; colours: string | null; unit_price: number; quantity: number; price_available?: boolean | number };
export type PortalCustomer = { id: number; code: string; name: string; phone: string; address: string };
export type PortalDraftArticle = { key: number; articleId: number; packId: number; mode: 'badge' | 'custom'; sets: string; colours: string[]; quantities: Record<string, Record<string, string>> };
export type PortalPoLine = { set_item_id: number; quantity: number; colour: string | null };
export const itemColours = (item: PortalItem) => [...new Set((item.colours || '').split(/[,;]/).map(c => c.trim()).filter(Boolean))];
export const isPriced = (item: PortalItem) => item.price_available !== false && Number(item.price_available) !== 0 && Number.isFinite(Number(item.unit_price)) && Number(item.unit_price) >= 0;
export function portalPacks(items: PortalItem[], articleId: number) {
  const packs = new Map<number, { id: number; name: string; items: PortalItem[] }>();
  items.filter(i => Number(i.article_id) === articleId).forEach(item => {
    const id = Number(item.set_template_id);
    if (!packs.has(id)) packs.set(id, { id, name: item.pack_name, items: [] });
    packs.get(id)!.items.push(item);
  });
  return [...packs.values()];
}
export function packColours(items: PortalItem[]) {
  const positive = items.filter(i => Number(i.quantity) > 0);
  return positive.length ? itemColours(positive[0]).filter(c => positive.every(i => itemColours(i).includes(c))) : [];
}
export function emptyPortalArticle(key: number, articleId = 0, items: PortalItem[] = []): PortalDraftArticle {
  return { key, articleId, packId: portalPacks(items, articleId)[0]?.id || 0, mode: 'badge', sets: '1', colours: [], quantities: {} };
}
function wholePieces(value: string | number) {
  const n = Number(value);
  if (!Number.isInteger(n) || n < 1 || n > 100000) throw new Error('Enter whole quantities from 1 to 100,000.');
  return n;
}
export function expandPortalArticle(draft: PortalDraftArticle, items: PortalItem[]): PortalPoLine[] {
  if (!draft.articleId) throw new Error('Choose an article for every order item.');
  const pack = portalPacks(items, draft.articleId).find(p => p.id === draft.packId);
  if (!pack) throw new Error('Choose an available size pack.');
  const result: PortalPoLine[] = [];
  if (draft.mode === 'badge') {
    const active = pack.items.filter(i => Number(i.quantity) > 0);
    if (!active.length || active.some(i => !isPriced(i))) throw new Error('This complete set has unavailable selling prices. Choose priced sizes using Customize.');
    const sets = wholePieces(draft.sets);
    const available = packColours(active);
    if (active.some(i => itemColours(i).length) && !draft.colours.length) throw new Error('Choose a colour for this complete set, or use Customize for different colours by size.');
    if (draft.colours.some(c => !available.includes(c))) throw new Error('A selected colour is unavailable in one or more sizes. Use Customize.');
    for (const colour of draft.colours.length ? [...new Set(draft.colours)] : [null]) {
      for (const item of active) result.push({ set_item_id: Number(item.id), quantity: wholePieces(Number(item.quantity) * sets), colour });
    }
  } else {
    for (const item of pack.items) {
      const values = draft.quantities[item.id];
      if (!values) continue;
      if (!Object.keys(values).length) throw new Error('Choose at least one colour for every selected size.');
      const available = itemColours(item);
      for (const [colour, value] of Object.entries(values)) {
        if (!isPriced(item)) throw new Error('A selected size has no configured selling price.');
        if (available.length ? !available.includes(colour) : colour !== '') throw new Error('Choose an available colour for each selected size.');
        result.push({ set_item_id: Number(item.id), quantity: wholePieces(value), colour: colour || null });
      }
    }
  }
  if (!result.length) throw new Error('Select at least one size and colour for every customized article.');
  return result;
}
export function portalOrderLines(drafts: PortalDraftArticle[], items: PortalItem[]) {
  if (!drafts.length) throw new Error('Add at least one article.');
  const lines = drafts.flatMap(d => expandPortalArticle(d, items));
  if (lines.length > 100) throw new Error('This PO has more than 100 size/colour lines. Split it into smaller POs.');
  return lines;
}
export function portalLineSummary(draft: PortalDraftArticle, items: PortalItem[]) {
  try {
    const lines = expandPortalArticle(draft, items);
    return { pieces: lines.reduce((s, l) => s + l.quantity, 0), total: lines.reduce((s, l) => s + l.quantity * Number(items.find(i => Number(i.id) === l.set_item_id)!.unit_price), 0) };
  } catch { return { pieces: 0, total: 0 }; }
}
