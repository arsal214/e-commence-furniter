import { Ionicons } from '@expo/vector-icons';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, KeyboardAvoidingView, Linking, Modal, Platform, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { SafeAreaView, Back, BG, Btn, CheckRow, Err, GOLD, INK, MUTED, NAVY, PRIVACY_URL, TERMS_URL, Title, GOOGLE_WEB_CLIENT_ID, WEB, call, inputStyle, socialLogin } from './common';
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
      {input('password', mode === 'register' ? 'Password (min 8)' : 'Password', { secureTextEntry: true })}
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

const MenuItem = ({ label, hint, onPress }) => (
  <Pressable onPress={onPress} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 14, marginBottom: 8 }}>
    <Text style={{ color: INK, fontWeight: '700' }}>{label}</Text>
    {hint ? <Text style={{ color: MUTED, fontSize: 12 }}>{hint}</Text> : null}
  </Pressable>
);

/** The "My account" tab, laid out like eBay's: header, Shopping, Selling. */
export function AccountMenu({ nav, auth }) {
  const needLogin = (name, params) => () => (auth ? nav.go(name, params) : nav.go('auth', { mode: 'login' }));
  return (
    <Screen>
      <ScrollView>
        <Pressable onPress={auth ? () => nav.go('profile') : () => nav.go('auth', { mode: 'login' })} style={{ flexDirection: 'row', alignItems: 'center', marginBottom: 16 }}>
          <View style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center' }}>
            <Text style={{ color: '#fff', fontWeight: '800', fontSize: 20 }}>{auth ? auth.user.name[0].toUpperCase() : '?'}</Text>
          </View>
          <Text style={{ color: INK, fontSize: 20, fontWeight: '800', marginLeft: 12 }}>{auth ? auth.user.name : 'Sign in'}</Text>
        </Pressable>
        <Text style={{ color: INK, fontSize: 18, fontWeight: '800', marginBottom: 8 }}>Shopping</Text>
        <MenuItem label="Saved" hint="Items you saved" onPress={needLogin('wishlist')} />
        <MenuItem label="Purchases" hint="Your order history and tracking" onPress={needLogin('orders')} />
        <MenuItem label="Messages" hint="Chats with sellers" onPress={needLogin('messages')} />
        <MenuItem label="Addresses" hint="Where we deliver" onPress={needLogin('addresses')} />
        <MenuItem label="Profile & security" hint="Name, password, delete account" onPress={needLogin('profile')} />
        <Text style={{ color: INK, fontSize: 18, fontWeight: '800', marginVertical: 8 }}>Selling</Text>
        <MenuItem label="Selling overview" hint="Listings, orders, payments and stats" onPress={() => nav.go('sell')} />
        <MenuItem label="List an item" hint="Add and edit listings on our website" onPress={() => Linking.openURL(`${WEB}/seller/products/create`)} />
        <Text style={{ color: INK, fontSize: 18, fontWeight: '800', marginVertical: 8 }}>About</Text>
        <MenuItem label="Privacy policy" onPress={() => Linking.openURL(PRIVACY_URL)} />
        <MenuItem label="Terms & conditions" onPress={() => Linking.openURL(TERMS_URL)} />
      </ScrollView>
    </Screen>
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
  const box = (v, set, ph, extra) => <TextInput value={v} onChangeText={set} placeholder={ph} autoCapitalize="none" style={inputStyle} {...extra} />;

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
            <Text style={{ color: INK, marginTop: 6 }}>This erases your details and cannot be undone. Orders stay on record without your name. Type DELETE and your password to confirm.</Text>
            {box(del.confirm, (v) => setDel({ ...del, confirm: v }), 'Type DELETE')}
            {box(del.current_password, (v) => setDel({ ...del, current_password: v }), 'Password', { secureTextEntry: true })}
            <Btn label="Permanently delete" onPress={remove} />
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

export function Messages({ nav, auth }) {
  const [list, setList] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => { if (auth) call('/conversations', {}, auth.token).then(setList).catch((e) => setErr(e.message)); }, [auth?.token]);
  if (!auth) return <GuestPrompt nav={nav} title="Messages" />;
  return (
    <Screen>
      <Back onPress={nav.back} />
      <Title>Messages</Title>
      {err ? <Err>{err}</Err> : !list ? <ActivityIndicator color={GOLD} /> : (
        <FlatList data={list} keyExtractor={(c) => String(c.id)} ListEmptyComponent={<Text>No messages yet. Open a product and tap "Message seller".</Text>}
          renderItem={({ item }) => (
            <Pressable onPress={() => nav.go('thread', { id: item.id, name: item.with })} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 12, marginBottom: 8 }}>
              <Text style={{ color: INK, fontWeight: item.unread ? '800' : '600' }}>{item.with}{item.unread ? `  (${item.unread} new)` : ''}</Text>
              <Text numberOfLines={1} style={{ color: MUTED }}>{item.last}</Text>
            </Pressable>
          )} />
      )}
    </Screen>
  );
}

/** One chat. Opened with { id } for an existing conversation, or { seller } to start one with a store. */
export function Thread({ nav, auth, params }) {
  const [id, setId] = useState(params.id || null);
  const [msgs, setMsgs] = useState([]);
  const [body, setBody] = useState('');
  const [err, setErr] = useState('');
  const list = useRef(null);

  const load = () => id && call(`/conversations/${id}`, {}, auth.token).then(setMsgs).catch((e) => setErr(e.message));
  useEffect(() => { load(); if (!id) return; const t = setInterval(load, 15000); return () => clearInterval(t); }, [id]);

  const send = async () => {
    const text = body.trim();
    if (!text) return;
    setErr('');
    try {
      if (id) await call(`/conversations/${id}`, { method: 'POST', body: { body: text } }, auth.token);
      else setId((await call('/conversations', { method: 'POST', body: { seller: params.seller, body: text } }, auth.token)).id);
      setBody('');
      if (id) load();
    } catch (e) { setErr(e.message); }
  };

  return (
    <Screen>
      <Back onPress={nav.back} />
      <Text style={{ fontSize: 20, fontWeight: '800', color: INK, marginVertical: 10 }}>{params.name}</Text>
      <FlatList ref={list} data={msgs} keyExtractor={(m) => String(m.id)} onContentSizeChange={() => list.current?.scrollToEnd({ animated: false })}
        ListEmptyComponent={<Text style={{ color: MUTED }}>Say hello.</Text>}
        renderItem={({ item }) => (
          <View style={{ alignSelf: item.mine ? 'flex-end' : 'flex-start', maxWidth: '80%', backgroundColor: item.mine ? GOLD : '#fff', borderRadius: 12, padding: 10, marginBottom: 6 }}>
            <Text style={{ color: item.mine ? '#fff' : INK }}>{item.body}</Text>
          </View>
        )} />
      <Err>{err}</Err>
      <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>
        <TextInput value={body} onChangeText={setBody} placeholder="Write a message" multiline maxLength={2000} style={{ ...inputStyle, flex: 1, marginTop: 0, maxHeight: 100 }} />
        <Pressable onPress={send}><Text style={{ color: GOLD, fontWeight: '800' }}>Send</Text></Pressable>
      </View>
    </Screen>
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
            {field('state', 'State (e.g. TX)', { autoCapitalize: 'characters', maxLength: 2 })}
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
