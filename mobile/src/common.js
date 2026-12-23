import * as WebBrowser from 'expo-web-browser';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { FlatList, Modal, Pressable, Text, TextInput, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

// The live site. For local testing put EXPO_PUBLIC_WEB_URL=http://10.0.2.2 in mobile/.env (see .env.example).
export const WEB = process.env.EXPO_PUBLIC_WEB_URL || 'https://peytonghalib.com';
export const PRIVACY_URL = `${WEB}/privacy-policy`;
export const TERMS_URL = `${WEB}/terms-and-conditions`;
export const API = `${WEB}/api/v1`;
export const NAVY = '#0F172A';
export const MAXW = 1000; // content stays readable on tablets
export const card = { backgroundColor: '#fff', borderRadius: 14, borderWidth: 1, borderColor: '#E5E7EB', shadowColor: '#111827', shadowOpacity: 0.06, shadowRadius: 8, shadowOffset: { width: 0, height: 2 }, elevation: 2 };
export const GOLD = '#EA580C', INK = '#111827', BG = '#F3F4F6', MUTED = '#6B7280';
// Site palette. GOLD is the brand accent (now the site's orange); the name is kept so every screen keeps working.
export const TabCtx = createContext(false); // true while the bottom tab bar is showing (it handles the bottom inset itself)
/** Keeps screens clear of the status bar / notch / nav bar on both platforms (RN's own SafeAreaView is iOS-only). */
export const SafeAreaView = ({ style, children }) => {
  const i = useSafeAreaInsets();
  const tab = useContext(TabCtx);
  return (
    <View style={{ flex: 1, backgroundColor: BG, paddingBottom: tab ? 0 : i.bottom }}>
      <View style={{ height: i.top, backgroundColor: NAVY }} />
      <View style={{ flex: 1, width: '100%', maxWidth: MAXW, alignSelf: 'center' }}><View style={style}>{children}</View></View>
    </View>
  );
};
export const inputStyle = { backgroundColor: '#fff', borderRadius: 12, padding: 14, marginTop: 10, borderWidth: 1, borderColor: '#E5E7EB', fontSize: 15, color: INK };

let onUnauthorized = null;
export const setUnauthorizedHandler = (fn) => { onUnauthorized = fn; };

export async function call(path, opts = {}, token) {
  const isForm = typeof FormData !== 'undefined' && opts.body instanceof FormData;
  const r = await fetch(API + path, {
    ...opts,
    headers: { Accept: 'application/json', ...(!isForm && { 'Content-Type': 'application/json' }), ...(token && { Authorization: `Bearer ${token}` }) },
    body: opts.body && (isForm ? opts.body : JSON.stringify(opts.body)),
  });
  // The API returns images as '/storage/...' or '/assets/...' paths; a phone needs the full address.
  const abs = (k, v) => (typeof v === 'string' && (v.startsWith('/storage/') || v.startsWith('/assets/')) ? WEB + v : v);
  const j = r.status === 204 ? {} : await r.text().then((t) => JSON.parse(t, abs)).catch(() => ({}));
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
  useEffect(() => { st.current = {}; setItems(null); if (path) fetchPage(true); }, [path, token]); // an empty path waits
  const [refreshing, setRefreshing] = useState(false);
  const reload = () => { st.current = {}; return fetchPage(true); };
  const refresh = async () => { setRefreshing(true); await reload(); setRefreshing(false); }; // pull-to-refresh
  return { items, err, more: () => fetchPage(false), reload, refreshing, refresh };
}

export const Btn = ({ label, onPress, solid = true, disabled }) => (
  <Pressable disabled={disabled} onPress={onPress} android_ripple={{ color: 'rgba(0,0,0,0.1)' }} style={({ pressed }) => ({ opacity: disabled ? 0.5 : pressed ? 0.85 : 1, backgroundColor: solid ? GOLD : '#fff', borderColor: GOLD, borderWidth: 1.5, minHeight: 48, paddingHorizontal: 16, justifyContent: 'center', borderRadius: 12, alignItems: 'center', marginTop: 10 })}>
    <Text style={{ color: solid ? '#fff' : GOLD, fontWeight: '800', fontSize: 15 }}>{label}</Text>
  </Pressable>
);

export const Stars = ({ n }) => <Text style={{ color: GOLD }}>{'★'.repeat(Math.round(n))}{'☆'.repeat(5 - Math.round(n))}</Text>;

export const Back = ({ onPress, label = 'Back' }) => (
  <Pressable onPress={onPress} hitSlop={12}><Text style={{ color: GOLD, fontWeight: '700', fontSize: 15 }}>{'‹'} {label}</Text></Pressable>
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

/** Tick box with a label (the label may contain links). */
export const CheckRow = ({ on, onPress, children, hint }) => (
  <Pressable onPress={onPress} accessibilityRole="checkbox" accessibilityState={{ checked: on }} style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 10, marginTop: 12 }}>
    <Ionicons name={on ? 'checkbox' : 'square-outline'} size={24} color={on ? GOLD : '#9CA3AF'} />
    <View style={{ flex: 1 }}>
      <Text style={{ color: INK, lineHeight: 20 }}>{children}</Text>
      {hint ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 2, lineHeight: 17 }}>{hint}</Text> : null}
    </View>
  </Pressable>
);


/** A password box with a show/hide eye. */
export function PasswordField({ value, onChangeText, placeholder = 'Password', style }) {
  const [show, setShow] = useState(false);
  return (
    <View style={{ justifyContent: 'center' }}>
      <TextInput placeholder={placeholder} placeholderTextColor="#9CA3AF" value={value} onChangeText={onChangeText} secureTextEntry={!show} autoCapitalize="none" autoCorrect={false} style={{ ...inputStyle, paddingRight: 48, ...style }} />
      <Pressable onPress={() => setShow(!show)} hitSlop={8} accessibilityLabel={show ? 'Hide password' : 'Show password'} style={{ position: 'absolute', right: 14, top: 10 + 14 }}>
        <Ionicons name={show ? 'eye-off-outline' : 'eye-outline'} size={22} color={MUTED} />
      </Pressable>
    </View>
  );
}

export const US_STATES = [['AL', 'Alabama'], ['AK', 'Alaska'], ['AZ', 'Arizona'], ['AR', 'Arkansas'], ['CA', 'California'], ['CO', 'Colorado'], ['CT', 'Connecticut'], ['DE', 'Delaware'], ['DC', 'District of Columbia'], ['FL', 'Florida'], ['GA', 'Georgia'], ['HI', 'Hawaii'], ['ID', 'Idaho'], ['IL', 'Illinois'], ['IN', 'Indiana'], ['IA', 'Iowa'], ['KS', 'Kansas'], ['KY', 'Kentucky'], ['LA', 'Louisiana'], ['ME', 'Maine'], ['MD', 'Maryland'], ['MA', 'Massachusetts'], ['MI', 'Michigan'], ['MN', 'Minnesota'], ['MS', 'Mississippi'], ['MO', 'Missouri'], ['MT', 'Montana'], ['NE', 'Nebraska'], ['NV', 'Nevada'], ['NH', 'New Hampshire'], ['NJ', 'New Jersey'], ['NM', 'New Mexico'], ['NY', 'New York'], ['NC', 'North Carolina'], ['ND', 'North Dakota'], ['OH', 'Ohio'], ['OK', 'Oklahoma'], ['OR', 'Oregon'], ['PA', 'Pennsylvania'], ['RI', 'Rhode Island'], ['SC', 'South Carolina'], ['SD', 'South Dakota'], ['TN', 'Tennessee'], ['TX', 'Texas'], ['UT', 'Utah'], ['VT', 'Vermont'], ['VA', 'Virginia'], ['WA', 'Washington'], ['WV', 'West Virginia'], ['WI', 'Wisconsin'], ['WY', 'Wyoming'], ['AS', 'American Samoa'], ['GU', 'Guam'], ['MP', 'Northern Mariana Islands'], ['PR', 'Puerto Rico'], ['VI', 'U.S. Virgin Islands'], ['AA', 'Armed Forces Americas'], ['AE', 'Armed Forces Europe'], ['AP', 'Armed Forces Pacific']];

/** Pick a US state from a list (stores the 2-letter code, which is what the server expects). */
export function StatePicker({ value, onChange, style }) {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const shown = US_STATES.filter(([c, n]) => !q || n.toLowerCase().includes(q.toLowerCase()) || c.toLowerCase() === q.toLowerCase());
  const name = US_STATES.find(([c]) => c === String(value).toUpperCase())?.[1];
  return (
    <>
      <Pressable onPress={() => { setQ(''); setOpen(true); }} style={{ ...inputStyle, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', ...style }}>
        <Text style={{ color: name ? INK : '#9CA3AF', fontSize: 15 }}>{name || 'State'}</Text>
        <Ionicons name="chevron-down" size={18} color={MUTED} />
      </Pressable>
      <Modal visible={open} animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={{ flex: 1, backgroundColor: '#fff', paddingTop: 40 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, gap: 10 }}>
            <TextInput autoFocus value={q} onChangeText={setQ} placeholder="Search state" placeholderTextColor="#9CA3AF" style={{ ...inputStyle, flex: 1, marginTop: 0 }} />
            <Pressable onPress={() => setOpen(false)} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '800' }}>Close</Text></Pressable>
          </View>
          <FlatList data={shown} keyboardShouldPersistTaps="handled" keyExtractor={([c]) => c} contentContainerStyle={{ padding: 16 }}
            renderItem={({ item: [c, n] }) => (
              <Pressable onPress={() => { onChange(c); setOpen(false); }} style={{ paddingVertical: 14, borderBottomWidth: 1, borderBottomColor: '#F3F4F6', flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text style={{ color: INK, fontSize: 16, fontWeight: c === String(value).toUpperCase() ? '800' : '400' }}>{n}</Text>
                <Text style={{ color: MUTED }}>{c}</Text>
              </Pressable>
            )} />
        </View>
      </Modal>
    </>
  );
}
