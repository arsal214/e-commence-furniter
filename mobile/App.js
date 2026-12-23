import { useEffect, useRef, useState } from 'react';
import { BackHandler, Linking, Platform, Pressable, StatusBar, Text, View } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import * as Notifications from 'expo-notifications';
import Constants from 'expo-constants';
import { Ionicons } from '@expo/vector-icons';
import { BlurView } from 'expo-blur';
import { GlassView, isLiquidGlassAvailable } from 'expo-glass-effect';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';
import { GOLD, INK, MUTED, TabCtx, call, setUnauthorizedHandler } from './src/common';
import { AccountMenu, Addresses, Auth, Blocked, Messages, Profile, Thread, WelcomeSheet } from './src/Account';
import Onboarding from './src/Onboarding';
import NotifySheet from './src/NotifySheet';
import { clearInterest } from './src/interest';
import { Analytics, Payments, Sell, SellerOrders } from './src/Seller';
import { Cart, CategoryPage, Checkout, Detail, Home, OrderDetail, Orders, Wishlist } from './src/Shop';

Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }) });

// This phone's Expo push token, or null (no permission yet, simulator, or no EAS projectId).
async function pushToken() {
  try {
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('default', { name: 'Orders and messages', importance: Notifications.AndroidImportance.HIGH }).catch(() => {});
    const projectId = Constants.expoConfig?.extra?.eas?.projectId ?? Constants.easConfig?.projectId;
    return (await Notifications.getExpoPushTokenAsync({ projectId })).data;
  } catch { return null; }
}

const SCREENS = {
  home: Home, category: CategoryPage, detail: Detail, cart: Cart, checkout: Checkout, wishlist: Wishlist, orders: Orders, order: OrderDetail,
  auth: Auth, account: AccountMenu, addresses: Addresses, profile: Profile, blocked: Blocked, messages: Messages, thread: Thread,
  sell: Sell, sorders: SellerOrders, payments: Payments, analytics: Analytics,
};
const TABS = [['home', 'Home', 'home'], ['wishlist', 'Saved', 'heart'], ['cart', 'Cart', 'cart'], ['account', 'Account', 'person'], ['sell', 'Sell', 'storefront']];

export default function App() {
  return <SafeAreaProvider><Main /></SafeAreaProvider>;
}

/** Floating tab bar: Liquid Glass on iOS 26+, frosted blur on older iPhones, a plain card on Android. */
function TabBg({ children }) {
  const shape = { flexDirection: 'row', borderRadius: 32, overflow: 'hidden' };
  if (Platform.OS === 'ios') {
    return isLiquidGlassAvailable()
      ? <GlassView glassEffectStyle="regular" style={shape}>{children}</GlassView>
      : <BlurView intensity={70} tint="light" style={{ ...shape, backgroundColor: 'rgba(255,255,255,0.6)' }}>{children}</BlurView>;
  }
  return <View style={{ flexDirection: 'row' }}>{children}</View>; // Android keeps the plain full-width bar
}

function Main() {
  const insets = useSafeAreaInsets();
  const [auth, setAuth] = useState(null);
  const [cart, setCart] = useState([]);
  const [stack, setStack] = useState([{ name: 'home' }]);
  const [push, setPush] = useState(null);
  const ready = useRef(false);
  const [loaded, setLoaded] = useState(false); // saved login read from the phone
  const [welcome, setWelcome] = useState(true); // sign-up popup, once per app open
  const [asked, setAsked] = useState(false); // popup opened by an action that needs an account (message, save, review...)
  const [intro, setIntro] = useState(null); // first-launch onboarding: null = still reading the flag

  const nav = {
    go: (name, params = {}) => setStack((s) => [...s, { name, params }]),
    back: () => setStack((s) => (s.length > 1 ? s.slice(0, -1) : s)),
    reset: (...names) => setStack(names.map((name) => ({ name }))),
  };
  const cur = stack[stack.length - 1];

  // Phone back button: one screen back; from a tab other than Home go to Home; only then leave the app.
  const [asBuyer, setAsBuyerState] = useState(false); // a seller browsing as a plain buyer
  const setAsBuyer = (v) => { setAsBuyerState(v); SecureStore.setItemAsync('buyer_mode', v ? '1' : '0').catch(() => {}); v ? nav.reset('home') : nav.reset('home', 'sell'); };
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      if (stack.length > 1) { nav.back(); return true; }
      if (cur.name !== 'home') { nav.reset('home'); return true; }
      return false;
    });
    return () => sub.remove();
  }, [stack]);

  useEffect(() => {
    SecureStore.getItemAsync('buyer_mode').then((v) => setAsBuyerState(v === '1')).catch(() => {});
    SecureStore.getItemAsync('seen_intro').then((v) => setIntro(!v)).catch(() => setIntro(false));
    SecureStore.getItemAsync('auth').then((v) => v && setAuth(JSON.parse(v))).finally(() => setLoaded(true));
    SecureStore.getItemAsync('cart').then((v) => { if (v) setCart(JSON.parse(v)); ready.current = true; });
  }, []);

  const saveAuth = (a) => { setAuth(a); return a ? SecureStore.setItemAsync('auth', JSON.stringify(a)) : SecureStore.deleteItemAsync('auth'); };
  const onAuth = (r, then) => {
    saveAuth(r);
    if (r.user.must_reset_password) nav.reset('home', 'profile');
    else if (then === 'cart') nav.reset('home', 'cart');
    else if (then === 'sell') nav.reset('home', 'sell'); // signed up wanting a store: show how to open one
    else nav.reset('home');
  };
  const onUser = (user) => saveAuth({ ...auth, user });
  const onLogout = (callApi = true) => {
    if (callApi && auth) call('/logout', { method: 'POST', body: { push_token: push } }, auth.token).catch(() => {});
    clearInterest();
    saveAuth(null); nav.reset('home');
  };
  // An expired or revoked token signs the person out instead of leaving the app half-working.
  const logoutRef = useRef(onLogout);
  logoutRef.current = onLogout;
  useEffect(() => { setUnauthorizedHandler(() => logoutRef.current(false)); }, []);

  const saveCart = (c) => { setCart(c); SecureStore.setItemAsync('cart', JSON.stringify(c)); };
  const cartApi = {
    add: (p, qty, color, size, price, offerId) => {
      const key = offerId ? `offer${offerId}` : [p.slug, color, size].join('|'); // an offer line keeps its agreed price and quantity
      if (offerId && cart.some((i) => i.key === key)) return;
      saveCart(cart.some((i) => i.key === key)
        ? cart.map((i) => (i.key === key ? { ...i, qty: Math.min(99, i.qty + qty), price } : i))
        : [...cart, { key, slug: p.slug, name: p.name, price, image: p.image, qty, color, size, offer_id: offerId }]);
    },
    setQty: (key, q) => saveCart(q < 1 ? cart.filter((i) => i.key !== key) : cart.map((i) => (i.key === key ? { ...i, qty: Math.min(99, q) } : i))),
    clear: () => saveCart([]),
  };

  // Push: register silently if already allowed, otherwise show our own ask first (at most once a week), then the phone's box.
  const [ask, setAsk] = useState(null); // null | { blocked }
  const register = async () => {
    const t = await pushToken();
    if (t) { setPush(t); call('/push-token', { method: 'POST', body: { token: t } }, auth.token).catch(() => {}); }
  };
  useEffect(() => {
    if (!auth) return;
    let off = false;
    (async () => {
      const p = await Notifications.getPermissionsAsync().catch(() => null);
      if (!p || off) return;
      if (p.granted) return register();
      const last = Number(await SecureStore.getItemAsync('push_asked').catch(() => 0)) || 0;
      if (Date.now() - last < 7 * 864e5) return;
      setTimeout(() => !off && setAsk({ blocked: !p.canAskAgain }), 1800);
    })();
    return () => { off = true; };
  }, [auth?.token]);
  const answerAsk = async (yes) => {
    const blocked = ask?.blocked;
    setAsk(null);
    SecureStore.setItemAsync('push_asked', String(Date.now())).catch(() => {});
    if (!yes) return;
    if (blocked) return Linking.openSettings();
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('default', { name: 'Orders and messages', importance: Notifications.AndroidImportance.HIGH }).catch(() => {}); // Android 13+ only asks once a channel exists
    const r = await Notifications.requestPermissionsAsync().catch(() => null);
    if (r?.granted) register();
  };

  // Tapping a notification opens the matching screen, and switches to seller or buyer mode if it belongs to the other one.
  const tapRef = useRef(null);
  tapRef.current = (d) => {
    if (!auth) return; // still loading the saved login, or signed out
    if (d.mode === 'seller' && auth?.user.is_seller && asBuyer) { setAsBuyerState(false); SecureStore.setItemAsync('buyer_mode', '0').catch(() => {}); }
    if (d.mode === 'buyer' && auth?.user.is_seller && !asBuyer) { setAsBuyerState(true); SecureStore.setItemAsync('buyer_mode', '1').catch(() => {}); }
    if (d.screen === 'order' && d.order) nav.go('order', { tracking: d.order });
    else if (d.screen === 'sorders') nav.go('sorders');
    else if (d.screen === 'thread' && d.id) nav.go('thread', { id: d.id });
    else if (d.screen === 'detail' && d.slug) nav.go('detail', { slug: d.slug });
    else if (d.screen === 'sell') nav.go('sell');
  };
  useEffect(() => {
    const open = (r) => tapRef.current(r.notification.request.content.data || {});
    const sub = Notifications.addNotificationResponseReceivedListener(open);
    Notifications.getLastNotificationResponseAsync().then((r) => r && open(r)).catch(() => {}); // app was closed when it was tapped
    return () => sub.remove();
  }, []);

  const finishIntro = (kind) => {
    SecureStore.setItemAsync('seen_intro', '1');
    setIntro(false); setWelcome(false);
    if (kind === 'login') nav.go('auth', { mode: 'login' });
  };
  if (intro === null) return <View style={{ flex: 1, backgroundColor: '#fff' }} />;
  if (intro && !auth) return <Onboarding onDone={finishIntro} />;

  const Screen = SCREENS[cur.name];
  const isTab = TABS.some(([k]) => k === cur.name);
  const count = cart.reduce((t, i) => t + i.qty, 0);

  return (
    <View style={{ flex: 1 }}>
      <StatusBar barStyle="light-content" backgroundColor="#0F172A" />
      <View style={{ flex: 1 }}>
        <TabCtx.Provider value={isTab}><Screen key={stack.length} askLogin={() => setAsked(true)} nav={nav} auth={auth} params={cur.params || {}} cart={cart} cartApi={cartApi} onAuth={onAuth} onUser={onUser} onLogout={onLogout} asBuyer={asBuyer} setAsBuyer={setAsBuyer} /></TabCtx.Provider>
      </View>
      <WelcomeSheet
        visible={loaded && !auth && (asked || (welcome && cur.name === 'home'))}
        onClose={() => { setWelcome(false); setAsked(false); }}
        onSignIn={() => { setWelcome(false); setAsked(false); nav.go('auth', { mode: 'login' }); }}
        onSocial={(r, then) => { setWelcome(false); setAsked(false); if (r.two_factor) nav.go('auth', { mode: 'login', challenge: r.challenge }); else onAuth(r, then); }}
      />
      <NotifySheet visible={!!ask} blocked={ask?.blocked} onAllow={() => answerAsk(true)} onLater={() => answerAsk(false)} />
      {isTab ? (
        <View style={Platform.OS === 'ios' ? { backgroundColor: '#F3F4F6', paddingHorizontal: 14, paddingTop: 6, paddingBottom: Math.max(insets.bottom, 10) } : { backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB', paddingBottom: insets.bottom + 4 }}>
        <TabBg>
          {TABS.filter(([k]) => !(k === 'sell' && auth?.user.is_seller && asBuyer)).map(([k, label, icon]) => {
            const on = cur.name === k;
            return (
              <Pressable key={k} onPress={() => nav.reset(k)} style={{ flex: 1, alignItems: 'center', paddingVertical: 8 }}>
                <View>
                  <Ionicons name={on ? icon : `${icon}-outline`} size={24} color={on ? GOLD : MUTED} />
                  {k === 'cart' && count ? (
                    <View style={{ position: 'absolute', top: -4, right: -10, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 }}>
                      <Text style={{ color: '#fff', fontSize: 11, fontWeight: '800' }}>{count}</Text>
                    </View>
                  ) : null}
                </View>
                <Text style={{ color: on ? GOLD : MUTED, fontWeight: on ? '800' : '500', fontSize: 11, marginTop: 2 }}>{label}</Text>
              </Pressable>
            );
          })}
        </TabBg>
        </View>
      ) : null}
    </View>
  );
}
