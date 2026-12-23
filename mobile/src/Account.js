import Constants from 'expo-constants';
import { Ionicons } from '@expo/vector-icons';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, KeyboardAvoidingView, Linking, Modal, Platform, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { SafeAreaView, Back, BG, Btn, CheckRow, Err, PasswordField, StatePicker, GOLD, INK, MUTED, NAVY, PRIVACY_URL, TERMS_URL, Title, GOOGLE_WEB_CLIENT_ID, WEB, call, inputStyle, socialLogin } from './common';
import { GuestPrompt } from './Shop';

const Screen = ({ children }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: 16 }}>{children}</SafeAreaView>;

/** "Continue with Apple / Google". Needs a development build; Apple only exists on iPhone. */
function SocialButtons({ onDone }) {
  const [err, setErr] = useState('');
  const apple = Platform.OS === 'ios';
  if (!apple && !GOOGLE_WEB_CLIENT_ID) return null;
  const go = async (kind) => {
    setErr('');
    try { const r = await socialLogin(kind); if (r) onDone(r); } catch (e) { setErr(e.message.includes('native') || e.message.includes('require') ? 'This sign-in needs the installed app, not Expo Go.' : e.message); }
  };
  const btn = (bg, fg, icon, label, kind) => (
    <Pressable onPress={() => go(kind)} style={({ pressed }) => ({ flex: 1, opacity: pressed ? 0.85 : 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, minHeight: 48, borderRadius: 12, backgroundColor: bg, borderWidth: 1, borderColor: bg === '#fff' ? '#E5E7EB' : bg })}>
      <Ionicons name={icon} size={20} color={fg} /><Text style={{ color: fg, fontWeight: '700' }}>{label}</Text>
    </Pressable>
  );
  return (
    <View style={{ marginTop: 18 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        <View style={{ flex: 1, height: 1, backgroundColor: '#E5E7EB' }} /><Text style={{ color: MUTED, fontSize: 12 }}>or continue with</Text><View style={{ flex: 1, height: 1, backgroundColor: '#E5E7EB' }} />
      </View>
      <View style={{ flexDirection: 'row', gap: 10, marginTop: 14 }}>
        {apple ? btn('#000', '#fff', 'logo-apple', 'Apple', 'apple') : null}
        {GOOGLE_WEB_CLIENT_ID ? btn('#fff', INK, 'logo-google', 'Google', 'google') : null}
      </View>
      <Err>{err}</Err>
    </View>
  );
}

export function Auth({ nav, params, onAuth }) {
  const [mode, setMode] = useState(params.mode || 'login');
  const [step, setStep] = useState(params.challenge ? '2fa' : 'form'); // form | 2fa | forgot
  const [f, setF] = useState({ name: params.prefill?.name || '', email: params.prefill?.email || '', password: '' });
  const [agree, setAgree] = useState(!!params.prefill?.agree); // Terms + Privacy ticked (required to register)
  const [sell, setSell] = useState(!!params.prefill?.sell);   // also wants to open a store
  const [code, setCode] = useState('');
  const [challenge, setChallenge] = useState(params.challenge || null);
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const set = (k) => (v) => setF({ ...f, [k]: v });
  const input = (k, ph, extra) => <TextInput placeholder={ph} value={f[k]} onChangeText={set(k)} autoCapitalize="none" style={inputStyle} {...extra} />;

  // A store is opened through the website's seller sign-up, which creates its own account.
  if (params.type === 'seller') {
    return (
      <Screen>
        <Back onPress={nav.back} />
        <Title>Sell on PeytonGhalib</Title>
        <Text style={{ color: INK, lineHeight: 20 }}>Seller accounts are opened on our website, where you add your business, ID and bank details. Once approved, sign in here with the same email to manage listings, orders and payouts.</Text>
        <Btn label="Open seller sign-up" onPress={() => Linking.openURL(`${WEB}/sell/signup`)} />
        <Btn label="Already a seller? Sign in" solid={false} onPress={() => nav.go('auth', { mode: 'login' })} />
      </Screen>
    );
  }

  const run = async (fn) => { setErr(''); setMsg(''); try { await fn(); } catch (e) { setErr(e.message); } };
  const submit = () => run(async () => {
    if (mode === 'register' && !agree) throw new Error('Please accept the Terms and Privacy Policy to continue.');
    const r = await call(mode === 'login' ? '/login' : '/register', { method: 'POST', body: mode === 'login' ? { email: f.email, password: f.password } : { ...f, terms: true, sell } });
    if (r.two_factor) { setChallenge(r.challenge); return setStep('2fa'); }
    onAuth(r, mode === 'register' && sell ? 'sell' : params.then);
  });
  const verify = () => run(async () => onAuth(await call('/login/two-factor', { method: 'POST', body: { challenge, code } }), params.then));
  const forgot = () => run(async () => setMsg((await call('/forgot-password', { method: 'POST', body: { email: f.email } })).message));

  if (step === '2fa') {
    return (
      <Screen>
        <Title>Two-step verification</Title>
        <Text style={{ color: INK }}>Enter the code from your authenticator app, or a backup code.</Text>
        <TextInput value={code} onChangeText={setCode} autoCapitalize="none" placeholder="Code" style={inputStyle} />
        <Err>{err}</Err>
        <Btn label="Verify" onPress={verify} />
        <Pressable onPress={() => setStep('form')}><Text style={{ color: GOLD, textAlign: 'center', marginTop: 16 }}>Back to sign in</Text></Pressable>
      </Screen>
    );
  }
  if (step === 'forgot') {
    return (
      <Screen>
        <Title>Reset password</Title>
        <Text style={{ color: INK }}>We will email you a link to choose a new password.</Text>
        {input('email', 'Email', { keyboardType: 'email-address' })}
        <Err>{err}</Err>
        {msg ? <Text style={{ color: 'green', marginTop: 8 }}>{msg}</Text> : null}
        <Btn label="Send reset link" onPress={forgot} />
        <Pressable onPress={() => setStep('form')}><Text style={{ color: GOLD, textAlign: 'center', marginTop: 16 }}>Back to sign in</Text></Pressable>
      </Screen>
    );
  }
  return (
    <Screen>
      <Back onPress={nav.back} />
      <Title>{mode === 'login' ? 'Welcome back' : 'Create account'}</Title>
      {mode === 'register' && input('name', 'Full name', { autoCapitalize: 'words' })}
      {input('email', 'Email', { keyboardType: 'email-address' })}
      <PasswordField value={f.password} onChangeText={set('password')} placeholder={mode === 'register' ? 'Password (min 8)' : 'Password'} />
      <Err>{err}</Err>
      <Btn label={mode === 'login' ? 'Sign in' : 'Sign up'} onPress={submit} />
      {mode === 'register' ? (
        <>
          <CheckRow on={agree} onPress={() => setAgree(!agree)}>
            I agree to the <Text style={{ color: GOLD, fontWeight: '700' }} onPress={() => Linking.openURL(TERMS_URL)}>Terms</Text> and <Text style={{ color: GOLD, fontWeight: '700' }} onPress={() => Linking.openURL(PRIVACY_URL)}>Privacy Policy</Text>
          </CheckRow>
          <CheckRow on={sell} onPress={() => setSell(!sell)} hint="You'll finish store verification (ID and bank details) on our website next.">I also want to sell on Peyton Ghalib</CheckRow>
        </>
      ) : null}
      <SocialButtons onDone={(r) => (r.two_factor ? (setChallenge(r.challenge), setStep('2fa')) : onAuth(r, params.then))} />
      {mode === 'login' ? <Pressable onPress={() => setStep('forgot')}><Text style={{ color: GOLD, textAlign: 'center', marginTop: 14 }}>Forgot password?</Text></Pressable> : null}
      <Pressable onPress={() => { setMode(mode === 'login' ? 'register' : 'login'); setErr(''); }}>
        <Text style={{ color: GOLD, textAlign: 'center', marginTop: 14 }}>{mode === 'login' ? 'New here? Create account' : 'Have an account? Sign in'}</Text>
      </Pressable>
    </Screen>
  );
}

const Row = ({ icon, label, hint, onPress, last, tint = GOLD }) => (
  <Pressable onPress={onPress} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', paddingVertical: 13, paddingHorizontal: 14, backgroundColor: pressed ? '#F9FAFB' : '#fff', borderBottomWidth: last ? 0 : 1, borderBottomColor: '#F3F4F6' })}>
    <View style={{ width: 38, height: 38, borderRadius: 12, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={20} color={tint} /></View>
    <View style={{ flex: 1, marginLeft: 12 }}>
      <Text style={{ color: INK, fontWeight: '700', fontSize: 15 }}>{label}</Text>
      {hint ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 1 }}>{hint}</Text> : null}
    </View>
    <Ionicons name="chevron-forward" size={18} color="#9CA3AF" />
  </Pressable>
);
const Group = ({ title, children }) => (
  <View style={{ marginTop: 22 }}>
    <Text style={{ color: MUTED, fontSize: 12, fontWeight: '800', letterSpacing: 1, marginBottom: 8, marginLeft: 4 }}>{title.toUpperCase()}</Text>
    <View style={{ backgroundColor: '#fff', borderRadius: 20, overflow: 'hidden', borderWidth: 1, borderColor: '#EEF0F3', shadowColor: '#0F172A', shadowOpacity: 0.05, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 2 }}>{children}</View>
  </View>
);

/** The Account tab: a navy profile header, quick shortcuts, then grouped lists. */
export function AccountMenu({ nav, auth, asBuyer, setAsBuyer, onLogout }) {
  const needLogin = (name, params) => () => (auth ? nav.go(name, params) : nav.go('auth', { mode: 'login' }));
  const seller = !!auth?.user.is_seller;
  const quick = [['bag-handle-outline', 'Orders', 'orders'], ['heart-outline', 'Saved', 'wishlist'], ['chatbubbles-outline', 'Messages', 'messages'], ['location-outline', 'Addresses', 'addresses']];
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView showsVerticalScrollIndicator={false} contentContainerStyle={{ paddingBottom: 24 }}>
        <View style={{ backgroundColor: NAVY, paddingHorizontal: 20, paddingTop: 18, paddingBottom: 56, borderBottomLeftRadius: 32, borderBottomRightRadius: 32, overflow: 'hidden' }}>
          <View style={{ position: 'absolute', top: -50, right: -40, width: 170, height: 170, borderRadius: 85, backgroundColor: GOLD, opacity: 0.18 }} />
          <View style={{ position: 'absolute', bottom: -60, left: -30, width: 130, height: 130, borderRadius: 65, backgroundColor: '#fff', opacity: 0.05 }} />
          <Pressable onPress={needLogin('profile')} style={{ flexDirection: 'row', alignItems: 'center' }}>
            <View style={{ width: 64, height: 64, borderRadius: 32, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', borderWidth: 3, borderColor: 'rgba(255,255,255,0.25)' }}>
              <Text style={{ color: '#fff', fontWeight: '900', fontSize: 26 }}>{auth ? (auth.user.name?.[0] || '?').toUpperCase() : '?'}</Text>
            </View>
            <View style={{ flex: 1, marginLeft: 14 }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Text numberOfLines={1} style={{ color: '#fff', fontSize: 21, fontWeight: '800', flexShrink: 1 }}>{auth ? auth.user.name : 'Welcome'}</Text>{auth ? <Ionicons name="checkmark-circle" size={18} color="#FB923C" /> : null}</View>
              <Text numberOfLines={1} style={{ color: '#CBD5E1', marginTop: 2 }}>{auth ? auth.user.email : 'Sign in to see your orders and saved items'}</Text>
              {seller ? <View style={{ alignSelf: 'flex-start', marginTop: 8, backgroundColor: 'rgba(234,88,12,0.25)', borderRadius: 20, paddingHorizontal: 10, paddingVertical: 3 }}><Text style={{ color: '#FDBA74', fontWeight: '800', fontSize: 12 }}>{asBuyer ? 'Seller · buyer mode' : 'Seller'}</Text></View> : null}
            </View>
            <Ionicons name="chevron-forward" size={20} color="#94A3B8" />
          </Pressable>
          {!auth ? <View style={{ marginTop: 16 }}><Btn label="Sign in or create account" onPress={() => nav.go('auth', { mode: 'login' })} /></View> : null}
        </View>

        <View style={{ paddingHorizontal: 16, marginTop: -34 }}>
          <View style={{ flexDirection: 'row', backgroundColor: '#fff', borderRadius: 20, paddingVertical: 14, borderWidth: 1, borderColor: '#E5E7EB', shadowColor: '#000', shadowOpacity: 0.08, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 4 }}>
            {quick.map(([icon, label, go]) => (
              <Pressable key={go} onPress={needLogin(go)} style={{ flex: 1, alignItems: 'center' }}>
                <View style={{ width: 46, height: 46, borderRadius: 16, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={22} color={GOLD} /></View>
                <Text style={{ color: INK, fontWeight: '700', fontSize: 12, marginTop: 6 }}>{label}</Text>
              </Pressable>
            ))}
          </View>

          {seller ? (
            <Group title="Selling">
              {asBuyer
                ? <Row icon="swap-horizontal" label="Switch to seller mode" hint="Back to your listings, orders and payouts" onPress={() => setAsBuyer(false)} last />
                : (<>
                  <Row icon="storefront-outline" label="Seller hub" hint="Listings, orders, payments and stats" onPress={() => nav.go('sell')} />
                  <Row icon="add-circle-outline" label="List an item" hint="Add and edit listings on our website" onPress={() => Linking.openURL(`${WEB}/seller/products/create`)} />
                  <Row icon="swap-horizontal" label="Switch to buyer mode" hint="Shop like a customer. Seller tools are hidden" onPress={() => setAsBuyer(true)} last />
                </>)}
            </Group>
          ) : (
            <Group title="Selling">
              <Row icon="storefront-outline" label="Sell on Peyton Ghalib" hint="See what you can do as a seller" onPress={() => nav.go('sell')} last />
            </Group>
          )}

          <Group title="Account">
            <Row icon="person-circle-outline" label="Profile & security" hint="Name, password, delete account" onPress={needLogin('profile')} />
            <Row icon="ban-outline" label="Blocked stores" hint="Stores you blocked" onPress={needLogin('blocked')} />
            <Row icon="notifications-outline" label="Notifications" hint="Orders, messages and offers alerts" onPress={() => Linking.openSettings()} last />
          </Group>

          <Group title="Help">
            <Row icon="headset-outline" label="Help & support" hint="Talk to our team" onPress={() => Linking.openURL(`${WEB}/support`)} />
            <Row icon="return-down-back-outline" label="Return policy" onPress={() => Linking.openURL(`${WEB}/return-policy`)} />
            <Row icon="car-outline" label="Shipping policy" onPress={() => Linking.openURL(`${WEB}/shipping-policy`)} last />
          </Group>

          <Group title="About">
            <Row icon="shield-checkmark-outline" label="Privacy policy" onPress={() => Linking.openURL(PRIVACY_URL)} />
            <Row icon="document-text-outline" label="Terms & conditions" onPress={() => Linking.openURL(TERMS_URL)} last />
          </Group>

          {auth ? (
            <Pressable onPress={() => onLogout()} style={({ pressed }) => ({ marginTop: 22, backgroundColor: pressed ? '#FEE2E2' : '#fff', borderRadius: 16, paddingVertical: 14, alignItems: 'center', flexDirection: 'row', justifyContent: 'center', gap: 8, borderWidth: 1, borderColor: '#FECACA' })}>
              <Ionicons name="log-out-outline" size={20} color="#B91C1C" /><Text style={{ color: '#B91C1C', fontWeight: '800' }}>Sign out</Text>
            </Pressable>
          ) : null}
          <View style={{ alignItems: 'center', marginTop: 24 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}><Ionicons name="lock-closed" size={13} color="#9CA3AF" /><Text style={{ color: '#9CA3AF', fontSize: 12 }}>Secure shopping · Peyton Ghalib</Text></View>
            <Text style={{ color: '#CBD5E1', fontSize: 11, marginTop: 4 }}>Version {Constants.expoConfig?.version || '1.0.0'}</Text>
          </View>
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

export function Profile({ nav, auth, onUser, onLogout }) {
  const [name, setName] = useState(auth.user.name);
  const [pw, setPw] = useState({ current_password: '', password: '' });
  const [del, setDel] = useState({ open: false, confirm: '', current_password: '' });
  const [msg, setMsg] = useState('');
  const [err, setErr] = useState('');
  const run = (fn) => async () => { setErr(''); setMsg(''); try { await fn(); } catch (e) { setErr(e.message); } };

  const saveName = run(async () => { onUser(await call('/me', { method: 'PATCH', body: { name } }, auth.token)); setMsg('Name saved.'); });
  const savePw = run(async () => { onUser(await call('/me/password', { method: 'POST', body: pw }, auth.token)); setPw({ current_password: '', password: '' }); setMsg('Password changed.'); });
  const remove = run(async () => { await call('/me', { method: 'DELETE', body: { confirm: del.confirm, current_password: del.current_password } }, auth.token); onLogout(false); });
  const box = (v, set, ph, extra) => extra?.secureTextEntry ? <PasswordField value={v} onChangeText={set} placeholder={ph} /> : <TextInput value={v} onChangeText={set} placeholder={ph} autoCapitalize="none" style={inputStyle} {...extra} />;

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Back onPress={nav.back} />
        <Title>Profile & security</Title>
        {auth.user.must_reset_password ? <Text style={{ color: '#C2410C', marginBottom: 8 }}>Your account was created with a temporary password. Please choose your own below.</Text> : null}
        <Text style={{ color: MUTED }}>{auth.user.email}</Text>
        {box(name, setName, 'Full name', { autoCapitalize: 'words' })}
        <Btn label="Save name" solid={false} onPress={saveName} />

        <Text style={{ color: INK, fontSize: 18, fontWeight: '800', marginTop: 24 }}>Change password</Text>
        {box(pw.current_password, (v) => setPw({ ...pw, current_password: v }), 'Current password', { secureTextEntry: true })}
        {box(pw.password, (v) => setPw({ ...pw, password: v }), 'New password (min 8)', { secureTextEntry: true })}
        <Btn label="Change password" solid={false} onPress={savePw} />

        {msg ? <Text style={{ color: 'green', marginTop: 10 }}>{msg}</Text> : null}
        <Err>{err}</Err>
        <Btn label="Sign out" onPress={() => onLogout(true)} />

        <Text style={{ color: 'crimson', fontSize: 18, fontWeight: '800', marginTop: 32 }}>Delete account</Text>
        {!del.open ? <Btn label="Delete my account" solid={false} onPress={() => setDel({ ...del, open: true })} /> : (
          <>
            <Text style={{ color: INK, marginTop: 6 }}>This erases your details and cannot be undone. Orders stay on record without your name. Type DELETE and your password to confirm (no password if you signed in with Apple or Google).</Text>
            {box(del.confirm, (v) => setDel({ ...del, confirm: v }), 'Type DELETE')}
            {box(del.current_password, (v) => setDel({ ...del, current_password: v }), 'Password (not needed for Apple / Google)', { secureTextEntry: true })}
            <Btn label="Permanently delete" onPress={remove} />
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const ago = (at) => {
  if (!at) return '';
  const d = new Date(String(at).replace(' ', 'T') + 'Z'); // the API sends UTC
  const m = Math.floor((Date.now() - d.getTime()) / 60000);
  if (m < 1) return 'now';
  if (m < 60) return `${m}m`;
  if (m < 1440) return `${Math.floor(m / 60)}h`;
  if (m < 10080) return `${Math.floor(m / 1440)}d`;
  return d.toLocaleDateString();
};
const clock = (at) => new Date(String(at).replace(' ', 'T') + 'Z').toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
const Avatar = ({ name, size = 48 }) => (
  <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: '#FED7AA' }}>
    <Text style={{ color: GOLD, fontWeight: '900', fontSize: size * 0.4 }}>{(name || '?')[0].toUpperCase()}</Text>
  </View>
);
const Bar = ({ left, children, right }) => (
  <View style={{ backgroundColor: NAVY, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12, paddingTop: 6, paddingBottom: 14, gap: 10 }}>
    {left}<View style={{ flex: 1 }}>{children}</View>{right}
  </View>
);
const BackBtn = ({ onPress }) => <Pressable onPress={onPress} accessibilityLabel="Back" hitSlop={8} style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.12)', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="chevron-back" size={24} color="#fff" /></Pressable>;

export function Messages({ nav, auth }) {
  const [list, setList] = useState(null);
  const [err, setErr] = useState('');
  const load = () => call('/conversations', {}, auth.token).then(setList).catch((e) => setErr(e.message));
  useEffect(() => { if (!auth) return; load(); const t = setInterval(load, 20000); return () => clearInterval(t); }, [auth?.token]);
  if (!auth) return <GuestPrompt nav={nav} title="Messages" />;
  const unread = (list || []).reduce((t, c) => t + c.unread, 0);
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <Bar left={<BackBtn onPress={nav.back} />}>
        <Text style={{ color: '#fff', fontSize: 20, fontWeight: '800' }}>Messages</Text>
        <Text style={{ color: '#CBD5E1', fontSize: 12 }}>{unread ? `${unread} unread` : 'You are all caught up'}</Text>
      </Bar>
      {err ? <View style={{ padding: 16 }}><Err>{err}</Err></View> : !list ? <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} /> : (
        <FlatList data={list} keyExtractor={(c) => String(c.id)} contentContainerStyle={{ padding: 14, flexGrow: 1 }}
          ListEmptyComponent={<View style={{ alignItems: 'center', marginTop: 60, paddingHorizontal: 30 }}>
            <View style={{ width: 84, height: 84, borderRadius: 42, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="chatbubbles-outline" size={40} color={GOLD} /></View>
            <Text style={{ color: INK, fontWeight: '800', fontSize: 18, marginTop: 16 }}>No messages yet</Text>
            <Text style={{ color: MUTED, textAlign: 'center', marginTop: 6, lineHeight: 20 }}>Open any product and tap "Message" to ask the seller a question.</Text>
          </View>}
          renderItem={({ item }) => {
            const offer = String(item.last || '').startsWith('[Offer]');
            return (
              <Pressable onPress={() => nav.go('thread', { id: item.id, name: item.with, canBlock: item.role === 'buyer' })} style={({ pressed }) => ({ backgroundColor: pressed ? '#F9FAFB' : '#fff', borderRadius: 18, padding: 14, marginBottom: 10, flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: item.unread ? '#FED7AA' : '#EEF0F3' })}>
                <Avatar name={item.with} />
                <View style={{ flex: 1, marginLeft: 12 }}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                    <Text numberOfLines={1} style={{ flex: 1, color: INK, fontWeight: item.unread ? '800' : '700', fontSize: 16 }}>{item.with}</Text>
                    <Text style={{ color: item.unread ? GOLD : '#9CA3AF', fontSize: 12, fontWeight: item.unread ? '800' : '500', marginLeft: 8 }}>{ago(item.at)}</Text>
                  </View>
                  <View style={{ flexDirection: 'row', alignItems: 'center', marginTop: 3, gap: 6 }}>
                    {offer ? <View style={{ backgroundColor: '#DCFCE7', borderRadius: 8, paddingHorizontal: 6, paddingVertical: 1 }}><Text style={{ color: '#15803D', fontSize: 11, fontWeight: '800' }}>OFFER</Text></View> : null}
                    <Text numberOfLines={1} style={{ flex: 1, color: item.unread ? INK : MUTED }}>{String(item.last || '').replace('[Offer] ', '')}</Text>
                    {item.unread ? <View style={{ minWidth: 22, height: 22, borderRadius: 11, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6 }}><Text style={{ color: '#fff', fontSize: 12, fontWeight: '800' }}>{item.unread}</Text></View> : null}
                  </View>
                </View>
              </Pressable>
            );
          }} />
      )}
    </SafeAreaView>
  );
}

/** One chat. Opened with { id } for an existing conversation, or { seller } to start one with a store. */
export function Thread({ nav, auth, params }) {
  const [id, setId] = useState(params.id || null);
  const [msgs, setMsgs] = useState([]);
  const [body, setBody] = useState('');
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const list = useRef(null);

  const load = () => id && call(`/conversations/${id}`, {}, auth.token).then(setMsgs).catch((e) => setErr(e.message));
  useEffect(() => { load(); if (!id) return; const t = setInterval(load, 8000); return () => clearInterval(t); }, [id]);

  const block = () => Alert.alert('Block this store?', 'You will not get messages from it and its items will leave your feed. You can unblock it later in Account > Blocked stores.', [
    { text: 'Cancel', style: 'cancel' },
    { text: 'Block', style: 'destructive', onPress: () => call(`/conversations/${id}/block`, { method: 'POST' }, auth.token).then(() => nav.back()).catch((e) => Alert.alert('Could not block', e.message)) },
  ]);
  const menu = () => Alert.alert(params.name || 'Chat', undefined, [
    { text: 'Report this chat', onPress: report },
    ...(params.canBlock ? [{ text: 'Block this store', style: 'destructive', onPress: block }] : []),
    { text: 'Cancel', style: 'cancel' },
  ]);
  const report = () => Alert.alert('Report this chat?', 'Our team will review the conversation. Use this for spam, abuse or anything unsafe.', [
    { text: 'Cancel', style: 'cancel' },
    { text: 'Report', style: 'destructive', onPress: () => call(`/conversations/${id}/report`, { method: 'POST', body: { reason: 'Reported from the app' } }, auth.token).then(() => Alert.alert('Thanks', 'We will look into it.')).catch((e) => Alert.alert('Could not report', e.message)) },
  ]);
  const send = async () => {
    const text = body.trim();
    if (!text || busy) return;
    setErr(''); setBusy(true);
    try {
      if (id) await call(`/conversations/${id}`, { method: 'POST', body: { body: text } }, auth.token);
      else setId((await call('/conversations', { method: 'POST', body: { seller: params.seller, body: text } }, auth.token)).id);
      setBody('');
      if (id) load();
    } catch (e) { setErr(e.message); } finally { setBusy(false); }
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <Bar left={<BackBtn onPress={nav.back} />} right={id ? <Pressable onPress={menu} hitSlop={8} accessibilityLabel='Chat options' style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.12)', alignItems: 'center', justifyContent: 'center' }}><Ionicons name='ellipsis-horizontal' size={20} color='#fff' /></Pressable> : <Avatar name={params.name} size={40} />}>
        <Text numberOfLines={1} style={{ color: '#fff', fontSize: 18, fontWeight: '800' }}>{params.name || 'Chat'}</Text>
        <Text style={{ color: '#CBD5E1', fontSize: 12 }}>Usually replies within a day</Text>
      </Bar>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <FlatList ref={list} data={msgs} keyExtractor={(m) => String(m.id)} contentContainerStyle={{ padding: 14, flexGrow: 1 }} onContentSizeChange={() => list.current?.scrollToEnd({ animated: false })}
          ListEmptyComponent={<View style={{ alignItems: 'center', marginTop: 50 }}><Ionicons name="hand-left-outline" size={36} color={GOLD} /><Text style={{ color: MUTED, marginTop: 8 }}>Say hello and ask your question.</Text></View>}
          renderItem={({ item }) => {
            const offer = item.body.startsWith('[Offer]');
            return (
              <View style={{ alignSelf: item.mine ? 'flex-end' : 'flex-start', maxWidth: '82%', marginBottom: 8 }}>
                <View style={{ backgroundColor: item.mine ? GOLD : '#fff', borderRadius: 18, borderBottomRightRadius: item.mine ? 4 : 18, borderBottomLeftRadius: item.mine ? 18 : 4, paddingHorizontal: 14, paddingVertical: 10, borderWidth: item.mine ? 0 : 1, borderColor: '#EEF0F3' }}>
                  {offer ? <Text style={{ color: item.mine ? '#FFEDD5' : '#15803D', fontSize: 11, fontWeight: '800', marginBottom: 2 }}>OFFER</Text> : null}
                  <Text style={{ color: item.mine ? '#fff' : INK, fontSize: 15, lineHeight: 21 }}>{offer ? item.body.replace('[Offer] ', '') : item.body}</Text>
                </View>
                <Text style={{ color: '#9CA3AF', fontSize: 11, marginTop: 3, alignSelf: item.mine ? 'flex-end' : 'flex-start' }}>{clock(item.at)}</Text>
              </View>
            );
          }} />
        {err ? <View style={{ paddingHorizontal: 14 }}><Err>{err}</Err></View> : null}
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 10, padding: 10, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB' }}>
          <TextInput value={body} onChangeText={setBody} placeholder="Write a message" placeholderTextColor="#9CA3AF" multiline maxLength={2000} style={{ flex: 1, maxHeight: 110, backgroundColor: '#F3F4F6', borderRadius: 22, paddingHorizontal: 16, paddingVertical: 10, fontSize: 15, color: INK }} />
          <Pressable onPress={send} disabled={!body.trim() || busy} accessibilityLabel="Send" style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: body.trim() ? GOLD : '#FDBA74', alignItems: 'center', justifyContent: 'center' }}>
            <Ionicons name="send" size={19} color="#fff" />
          </Pressable>
        </View>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

/** Stores this shopper blocked, with Unblock. */
export function Blocked({ nav, auth }) {
  const [list, setList] = useState(null);
  const load = () => call('/blocks', {}, auth.token).then(setList).catch(() => setList([]));
  useEffect(() => { load(); }, []);
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <Bar left={<BackBtn onPress={nav.back} />}><Text style={{ color: '#fff', fontSize: 20, fontWeight: '800' }}>Blocked stores</Text></Bar>
      {!list ? <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} /> : (
        <FlatList data={list} keyExtractor={(b) => String(b.id)} contentContainerStyle={{ padding: 14 }}
          ListEmptyComponent={<Text style={{ color: MUTED, textAlign: 'center', marginTop: 40 }}>You have not blocked any store.</Text>}
          renderItem={({ item }) => (
            <View style={{ backgroundColor: '#fff', borderRadius: 16, padding: 14, marginBottom: 10, flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: '#EEF0F3' }}>
              <Avatar name={item.name} size={42} />
              <Text numberOfLines={1} style={{ flex: 1, marginLeft: 12, color: INK, fontWeight: '700' }}>{item.name}</Text>
              <Pressable onPress={() => call(`/blocks/${item.id}`, { method: 'DELETE' }, auth.token).then(load)} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '800' }}>Unblock</Text></Pressable>
            </View>
          )} />
      )}
    </SafeAreaView>
  );
}

const EMPTY = { label: '', name: '', phone: '', address: '', address2: '', city: '', state: '', zip: '' };

export function Addresses({ nav, auth }) {
  const [list, setList] = useState(null);
  const [form, setForm] = useState(null);
  const [err, setErr] = useState('');
  const load = () => call('/addresses', {}, auth.token).then(setList).catch((e) => setErr(e.message));
  useEffect(() => { load(); }, []);
  const run = (fn) => async () => { setErr(''); try { await fn(); load(); } catch (e) { setErr(e.message); } };
  const save = run(async () => { await call('/addresses', { method: 'POST', body: form }, auth.token); setForm(null); });
  const field = (k, ph, extra) => <TextInput placeholder={ph} value={form[k]} onChangeText={(v) => setForm({ ...form, [k]: v })} style={inputStyle} {...extra} />;
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Back onPress={nav.back} />
        <Title>Addresses</Title>
        <Err>{err}</Err>
        {!list ? <ActivityIndicator color={GOLD} /> : list.map((a) => (
          <View key={a.id} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 12, marginBottom: 8 }}>
            <Text style={{ color: INK, fontWeight: '700' }}>{a.label}{a.is_default ? '  (default)' : ''}</Text>
            <Text style={{ color: INK }}>{a.name}</Text>
            <Text style={{ color: MUTED }}>{[a.address, a.address2, a.city, a.state, a.zip].filter(Boolean).join(', ')}</Text>
            <View style={{ flexDirection: 'row', gap: 20, marginTop: 8 }}>
              {!a.is_default ? <Pressable onPress={run(() => call(`/addresses/${a.id}/default`, { method: 'POST' }, auth.token))}><Text style={{ color: GOLD, fontWeight: '700' }}>Make default</Text></Pressable> : null}
              <Pressable onPress={run(() => call(`/addresses/${a.id}`, { method: 'DELETE' }, auth.token))}><Text style={{ color: 'crimson', fontWeight: '700' }}>Remove</Text></Pressable>
            </View>
          </View>
        ))}
        {list && !list.length && !form ? <Text style={{ color: MUTED }}>No saved addresses yet.</Text> : null}
        {form ? (
          <>
            {field('label', 'Label (Home, Work...)')}
            {field('name', 'Full name')}
            {field('phone', 'Phone (optional)', { keyboardType: 'phone-pad' })}
            {field('address', 'Street address')}
            {field('address2', 'Apt, suite (optional)')}
            {field('city', 'City')}
            <StatePicker value={form.state} onChange={(v) => setForm({ ...form, state: v })} />
            {field('zip', 'ZIP')}
            <Btn label="Save address" onPress={save} />
            <Btn label="Cancel" solid={false} onPress={() => setForm(null)} />
          </>
        ) : <Btn label="+ Add address" onPress={() => setForm({ ...EMPTY, name: auth.user.name })} />}
        <Text style={{ color: MUTED, marginTop: 12, fontSize: 12 }}>We deliver to US addresses.</Text>
      </ScrollView>
    </SafeAreaView>
  );
}

const SheetField = ({ icon, style, right, ...props }) => (
  <View style={[{ flexDirection: 'row', alignItems: 'center', backgroundColor: '#F9FAFB', borderWidth: 1, borderColor: '#E5E7EB', borderRadius: 12, paddingHorizontal: 12, marginTop: 12 }, style]}>
    <Ionicons name={icon} size={19} color="#9CA3AF" />
    <TextInput placeholderTextColor="#9CA3AF" {...props} style={{ flex: 1, paddingVertical: 14, paddingLeft: 10, fontSize: 16, color: INK }} />
    {right}
  </View>
);

/** Pops up over Home for signed-out visitors: soft peach header with perks, white form below. */
export function WelcomeSheet({ visible, onClose, onSignIn, onSocial }) {
  const [email, setEmail] = useState('');
  const [first, setFirst] = useState('');
  const [last, setLast] = useState('');
  const [pw, setPw] = useState('');
  const [showPw, setShowPw] = useState(false);
  const [agree, setAgree] = useState(false);
  const [sell, setSell] = useState(false);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const ok = /\S+@\S+\.\S+/.test(email) && first.trim() && last.trim() && pw.length >= 8 && agree;
  // Creates the buyer account right here; `sell` only records that they want a store (see Sell tab).
  const create = async () => {
    setBusy(true); setErr('');
    try {
      const r = await call('/register', { method: 'POST', body: { name: `${first.trim()} ${last.trim()}`, email: email.trim(), password: pw, terms: true, sell } });
      onSocial(r, sell ? 'sell' : undefined);
    } catch (e) { setErr(e.message); } finally { setBusy(false); }
  };
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, backgroundColor: 'rgba(17,24,39,0.45)' }}>
        <Pressable style={{ flex: 1 }} onPress={onClose} accessibilityLabel="Close" />
        <View style={{ maxHeight: '94%', backgroundColor: '#fff', borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', width: '100%', maxWidth: 560, alignSelf: 'center' }}>
          <ScrollView bounces={false} keyboardShouldPersistTaps="handled" showsVerticalScrollIndicator={false}>
            <View style={{ backgroundColor: '#FFF1E8', padding: 24, paddingBottom: 34, overflow: 'hidden' }}>
              <View style={{ position: 'absolute', top: -40, right: -30, width: 150, height: 150, borderRadius: 75, backgroundColor: GOLD, opacity: 0.14 }} />
              <View style={{ position: 'absolute', top: 60, right: 50, width: 56, height: 56, borderRadius: 28, backgroundColor: GOLD, opacity: 0.1 }} />
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                  <View style={{ width: 36, height: 36, borderRadius: 10, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: '#fff', fontWeight: '800' }}>PG</Text></View>
                  <Text style={{ color: INK, fontWeight: '800', fontSize: 16 }}>Peyton Ghalib</Text>
                </View>
                <Pressable onPress={onClose} accessibilityLabel="Close" hitSlop={8} style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center', elevation: 2 }}>
                  <Ionicons name="close" size={22} color={INK} />
                </Pressable>
              </View>
              <Text style={{ color: INK, fontSize: 28, fontWeight: '900', marginTop: 20 }}>Create your account</Text>
            </View>
            <View style={{ backgroundColor: '#fff', marginTop: -20, borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 28 }}>
              <SheetField icon="mail-outline" placeholder="Email address" value={email} onChangeText={setEmail} autoCapitalize="none" keyboardType="email-address" />
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <SheetField style={{ flex: 1 }} icon="person-outline" placeholder="First name" value={first} onChangeText={setFirst} autoCapitalize="words" />
                <SheetField style={{ flex: 1 }} icon="person-outline" placeholder="Last name" value={last} onChangeText={setLast} autoCapitalize="words" />
              </View>
              <SheetField icon="lock-closed-outline" placeholder="Password (min 8 characters)" value={pw} onChangeText={setPw} secureTextEntry={!showPw} autoCapitalize="none" right={<Pressable onPress={() => setShowPw(!showPw)} hitSlop={10}><Ionicons name={showPw ? 'eye-off-outline' : 'eye-outline'} size={20} color="#9CA3AF" /></Pressable>} />
              <CheckRow on={agree} onPress={() => setAgree(!agree)}>
                I agree to the <Text style={{ color: GOLD, fontWeight: '700' }} onPress={() => Linking.openURL(TERMS_URL)}>Terms</Text> and <Text style={{ color: GOLD, fontWeight: '700' }} onPress={() => Linking.openURL(PRIVACY_URL)}>Privacy Policy</Text>
              </CheckRow>
              <CheckRow on={sell} onPress={() => setSell(!sell)} hint="You'll finish store verification (ID and bank details) on our website next.">I also want to sell on Peyton Ghalib</CheckRow>
              <Err>{err}</Err>
              <View style={{ marginTop: 8 }}>
                <Btn label={busy ? 'Creating account...' : 'Create account'} disabled={!ok || busy} onPress={create} />
              </View>
              <SocialButtons onDone={onSocial} />
              <Pressable onPress={onSignIn} hitSlop={8}><Text style={{ color: MUTED, textAlign: 'center', marginTop: 16 }}>Already have an account? <Text style={{ color: GOLD, fontWeight: '800' }}>Sign in</Text></Text></Pressable>
            </View>
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
