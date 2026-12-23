import { useEffect, useRef, useState } from 'react';
import { BackHandler, Platform, Pressable, StatusBar, Text, View } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import * as Notifications from 'expo-notifications';
import Constants from 'expo-constants';
import { Ionicons } from '@expo/vector-icons';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';
import { GOLD, INK, MUTED, TabCtx, call, setUnauthorizedHandler } from './src/common';
import { AccountMenu, Addresses, Auth, Messages, Profile, Thread, WelcomeSheet } from './src/Account';
import Onboarding from './src/Onboarding';
import { clearInterest } from './src/interest';
import { Analytics, Payments, Sell, SellerOrders } from './src/Seller';
import { Cart, CategoryPage, Checkout, Detail, Home, OrderDetail, Orders, Wishlist } from './src/Shop';

Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }) });

// Returns this phone's Expo push token, or null (no permission, simulator, or no EAS projectId yet).
async function pushToken() {
  try {
    if (Platform.OS === 'android') await Notifications.setNotificationChannelAsync('default', { name: 'Orders', importance: Notifications.AndroidImportance.HIGH });
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') ({ status } = await Notifications.requestPermissionsAsync());
    if (status !== 'granted') return null;
    const projectId = Constants.expoConfig?.extra?.eas?.projectId ?? Constants.easConfig?.projectId;
    return (await Notifications.getExpoPushTokenAsync({ projectId })).data;
  } catch { return null; }
}

const SCREENS = {
  home: Home, category: CategoryPage, detail: Detail, cart: Cart, checkout: Checkout, wishlist: Wishlist, orders: Orders, order: OrderDetail,
  auth: Auth, account: AccountMenu, addresses: Addresses, profile: Profile, messages: Messages, thread: Thread,
  sell: Sell, sorders: SellerOrders, payments: Payments, analytics: Analytics,
};
const TABS = [['home', 'Home', 'home'], ['wishlist', 'Saved', 'heart'], ['cart', 'Cart', 'cart'], ['account', 'Account', 'person'], ['sell', 'Sell', 'storefront']];

export default function App() {
  return <SafeAreaProvider><Main /></SafeAreaProvider>;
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
  useEffect(() => {
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      if (stack.length > 1) { nav.back(); return true; }
      if (cur.name !== 'home') { nav.reset('home'); return true; }
      return false;
    });
    return () => sub.remove();
  }, [stack]);

  useEffect(() => {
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

  // Register this phone for push once signed in.
  useEffect(() => {
    if (!auth) return;
    pushToken().then((t) => { if (t) { setPush(t); call('/push-token', { method: 'POST', body: { token: t } }, auth.token).catch(() => {}); } });
  }, [auth?.token]);

  // Tapping a notification opens the matching screen.
  useEffect(() => {
    const sub = Notifications.addNotificationResponseReceivedListener((r) => {
      const d = r.notification.request.content.data || {};
      if (d.screen === 'order' && d.order) nav.go('order', { tracking: d.order });
      else if (d.screen === 'sorders') nav.go('sorders');
    });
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
        <TabCtx.Provider value={isTab}><Screen key={stack.length} askLogin={() => setAsked(true)} nav={nav} auth={auth} params={cur.params || {}} cart={cart} cartApi={cartApi} onAuth={onAuth} onUser={onUser} onLogout={onLogout} /></TabCtx.Provider>
      </View>
      <WelcomeSheet
        visible={loaded && !auth && (asked || (welcome && cur.name === 'home'))}
        onClose={() => { setWelcome(false); setAsked(false); }}
        onSignIn={() => { setWelcome(false); setAsked(false); nav.go('auth', { mode: 'login' }); }}
        onSocial={(r, then) => { setWelcome(false); setAsked(false); if (r.two_factor) nav.go('auth', { mode: 'login', challenge: r.challenge }); else onAuth(r, then); }}
      />
      {isTab ? (
        <View style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB', paddingBottom: insets.bottom + 6, paddingTop: 8 }}>
          {TABS.map(([k, label, icon]) => {
            const on = cur.name === k;
            return (
              <Pressable key={k} onPress={() => nav.reset(k)} style={{ flex: 1, alignItems: 'center' }}>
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
        </View>
      ) : null}
    </View>
  );
}
