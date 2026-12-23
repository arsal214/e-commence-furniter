import * as SecureStore from 'expo-secure-store';

// What this phone's shopper looks at, kept on the phone and sent with the product feed so it can rank products.
// Works for guests too; signed-in users additionally get their orders and wishlist counted on the server.
const KEY = 'interest';
const MAX = { viewed: 20, cats: 8, terms: 6 };
let data = { viewed: [], cats: [], terms: [] };
let loading = null;

export const loadInterest = () => (loading ||= SecureStore.getItemAsync(KEY).then((v) => { if (v) data = { ...data, ...JSON.parse(v) }; }).catch(() => {}));

// Most recent first, no duplicates.
function note(kind, value) {
  if (!value) return;
  data[kind] = [value, ...data[kind].filter((x) => x !== value)].slice(0, MAX[kind]);
  SecureStore.setItemAsync(KEY, JSON.stringify(data)).catch(() => {});
}
export const noteView = (slug) => note('viewed', slug);
export const noteCategory = (slug) => note('cats', slug);
export const noteSearch = (term) => term.trim().length >= 3 && note('terms', term.trim().toLowerCase());

/** Query-string part for /products. */
export const interestQuery = () => Object.entries(data).filter(([, v]) => v.length).map(([k, v]) => `${k}=${encodeURIComponent(v.join(','))}`).join('&');

/** On sign-out the next person on this phone starts fresh. */
export const clearInterest = () => { data = { viewed: [], cats: [], terms: [] }; SecureStore.deleteItemAsync(KEY).catch(() => {}); };
