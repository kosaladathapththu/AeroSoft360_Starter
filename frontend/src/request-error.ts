/** Preserve useful field validation messages instead of a generic API summary. */
export function requestError(data: any, status: number): string {
  const fields = Object.values(data?.errors || {}).flat().filter(value => typeof value === 'string' && value.trim());
  if (fields.length) return [...new Set(fields)].join(' ');
  if (typeof data?.message === 'string' && data.message.trim()) return data.message;
  if (status === 401) return 'Your session expired. Sign in again before saving.';
  if (status === 403) return 'Your account does not have permission to save this record.';
  if (status >= 500) return 'The server could not save this record. Check the server error log for this request.';
  return `Unable to save this record (HTTP ${status}). Please try again.`;
}
