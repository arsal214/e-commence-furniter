import * as WebBrowser from 'expo-web-browser';
import { useEffect, useRef, useState } from 'react';
import { Pressable, Text, View } from 'react-native';

// The live site. For local testing put EXPO_PUBLIC_WEB_URL=http://10.0.2.2 in mobile/.env (see .env.example).
export const WEB = process.env.EXPO_PUBLIC_WEB_URL || 'https://peytonghalib.com';
export const PRIVACY_URL = `${WEB}/privacy-policy`;
export const TERMS_URL = `${WEB}/terms-and-conditions`;
export const API = `${WEB}/api/v1`;
export const GOLD = '#bb976d', INK = '#1f1a14', BG = '#faf7f3', MUTED = '#7a6a55';
export const inputStyle = { backgroundColor: '#fff', borderRadius: 10, padding: 12, marginTop: 10, borderWidth: 1, borderColor: '#e8dccb' };

let onUnauthorized = null;
export const setUnauthorizedHandler = (fn) => { onUnauthorized = fn; };

export async function call(path, opts = {}, token) {
  const isForm = typeof FormData !== 'undefined' && opts.body instanceof FormData;
  const r = await fetch(API + path, {
    ...opts,
    headers: { Accept: 'application/json', ...(!isForm && { 'Content-Type': 'application/json' }), ...(token && { Authorization: `Bearer ${token}` }) },
    body: opts.body && (isForm ? opts.body : JSON.stringify(opts.body)),
  });
  const j = r.status === 204 ? {} : await r.json().catch(() => ({}));
  if (r.status === 401 && token && onUnauthorized) onUnauthorized(); // token expired or revoked
  if (!r.ok) throw new Error((j.errors && Object.values(j.errors).flat()[0]) || j.message || 'Something went wrong');
  return j;
}

/** Loads a Laravel-paginated list page by page. more() for onEndReached, reload() after a change. */
export function usePaged(path, token) {
  const [items, setItems] = useState(null);
  const [err, setErr] = useState('');
  const st = useRef({});
  const fetchPage = async (reset) => {
    const s = st.current;
    if (s.busy || (!reset && s.last)) return;
    s.busy = true;
    const page = reset ? 1 : (s.page || 0) + 1;
    try {
      const r = await call(`${path}${path.includes('?') ? '&' : '?'}page=${page}`, {}, token);
      if (s !== st.current) return; // the list changed (new search) while this was loading
      s.page = page; s.last = r.current_page >= r.last_page;
      setItems((prev) => (reset || !prev ? r.data : [...prev, ...r.data]));
      setErr('');
    } catch (e) { if (s === st.current) setErr(e.message); } finally { s.busy = false; }
  };
  useEffect(() => { st.current = {}; setItems(null); fetchPage(true); }, [path, token]);
  const [refreshing, setRefreshing] = useState(false);
  const reload = () => { st.current = {}; return fetchPage(true); };
  const refresh = async () => { setRefreshing(true); await reload(); setRefreshing(false); }; // pull-to-refresh
  return { items, err, more: () => fetchPage(false), reload, refreshing, refresh };
}

export const Btn = ({ label, onPress, solid = true, disabled }) => (
  <Pressable disabled={disabled} onPress={onPress} style={{ opacity: disabled ? 0.5 : 1, backgroundColor: solid ? GOLD : 'transparent', borderColor: GOLD, borderWidth: 1.5, padding: 14, borderRadius: 10, alignItems: 'center', marginTop: 10 }}>
    <Text style={{ color: solid ? '#fff' : GOLD, fontWeight: '700' }}>{label}</Text>
  </Pressable>
);

export const Stars = ({ n }) => <Text style={{ color: GOLD }}>{'★'.repeat(Math.round(n))}{'☆'.repeat(5 - Math.round(n))}</Text>;

export const Back = ({ onPress, label = 'Back' }) => (
  <Pressable onPress={onPress}><Text style={{ color: GOLD, fontWeight: '700' }}>{'<'} {label}</Text></Pressable>
);

export const Title = ({ children }) => <Text style={{ fontSize: 24, fontWeight: '800', color: INK, marginVertical: 12 }}>{children}</Text>;

export const money = (n) => `$${Number(n).toFixed(2)}`;
export const Err = ({ children }) => (children ? <Text style={{ color: 'crimson', marginVertical: 6 }}>{children}</Text> : null);
export const Row = ({ children, style }) => <View style={[{ flexDirection: 'row', alignItems: 'center' }, style]}>{children}</View>;

// Native card / Apple Pay / Google Pay sheet. Returns 'paid' or 'canceled'; falls back to the website's pay page
// where the Stripe native module is missing (Expo Go).
export async function payOrder(tracking, payUrl, token) {
  const s = await call(`/orders/${tracking}/pay`, { method: 'POST' }, token);
  let stripe;
  try {
    stripe = require('@stripe/stripe-react-native');
    await stripe.initStripe({ publishableKey: s.publishable_key, merchantIdentifier: 'merchant.com.peytonghalib.app', urlScheme: 'peytonghalib' });
  } catch {
    await WebBrowser.openBrowserAsync(payUrl);
    return 'canceled';
  }
  const init = await stripe.initPaymentSheet({
    paymentIntentClientSecret: s.client_secret, merchantDisplayName: 'Peyton Ghalib', returnURL: 'peytonghalib://stripe-redirect',
    applePay: { merchantCountryCode: 'US' }, googlePay: { merchantCountryCode: 'US', currencyCode: 'USD', testEnv: s.test },
    defaultBillingDetails: { name: s.name, email: s.email },
  });
  if (init.error) throw new Error(init.error.message);
  const r = await stripe.presentPaymentSheet();
  if (!r.error) return 'paid';
  if (r.error.code === 'Canceled') return 'canceled';
  throw new Error(r.error.message);
}

export const GOOGLE_WEB_CLIENT_ID = process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID;

/** Google / Apple sign-in through the phone's own dialog. Returns the server's login reply, or null if cancelled. */
export async function socialLogin(kind) {
  if (kind === 'apple') {
    const A = require('expo-apple-authentication');
    try {
      const c = await A.signInAsync({ requestedScopes: [A.AppleAuthenticationScope.FULL_NAME, A.AppleAuthenticationScope.EMAIL] });
      const name = [c.fullName?.givenName, c.fullName?.familyName].filter(Boolean).join(' ');
      return await call('/auth/apple', { method: 'POST', body: { identity_token: c.identityToken, name } });
    } catch (e) { if (e.code === 'ERR_REQUEST_CANCELED') return null; throw e; }
  }
  const { GoogleSignin, statusCodes } = require('@react-native-google-signin/google-signin');
  GoogleSignin.configure({ webClientId: GOOGLE_WEB_CLIENT_ID });
  try {
    await GoogleSignin.hasPlayServices();
    const r = await GoogleSignin.signIn();
    if (r.type === 'cancelled') return null;
    return await call('/auth/google', { method: 'POST', body: { id_token: r.data.idToken } });
  } catch (e) { if (e.code === statusCodes.SIGN_IN_CANCELLED) return null; throw e; }
}
