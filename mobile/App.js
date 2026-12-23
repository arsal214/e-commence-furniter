import { useEffect, useRef, useState } from 'react';
import { BackHandler, Platform, Pressable, StatusBar, Text, View } from 'react-native';
import * as SecureStore from 'expo-secure-store';
import * as Notifications from 'expo-notifications';
import Constants from 'expo-constants';
import { GOLD, INK, call, setUnauthorizedHandler } from './src/common';
import { AccountMenu, Addresses, Auth, Messages, Profile, Thread, WelcomeSheet } from './src/Account';
import { Analytics, Payments, Sell, SellerOrders } from './src/Seller';
import { Cart, Checkout, Detail, Home, OrderDetail, Orders, Wishlist } from './src/Shop';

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
  home: Home, detail: Detail, cart: Cart, checkout: Checkout, wishlist: Wishlist, orders: Orders, order: OrderDetail,
  auth: Auth, account: AccountMenu, addresses: Addresses, profile: Profile, messages: Messages, thread: Thread,
  sell: Sell, sorders: SellerOrders, payments: Payments, analytics: Analytics,
};
const TABS = [['home', 'Home'], ['wishlist', 'Saved'], ['cart', 'Cart'], ['account', 'Account'], ['sell', 'Sell']];

export default function App() {
  const [auth, setAuth] = useState(null);
  const [cart, setCart] = useState([]);
  const [stack, setStack] = useState([{ name: 'home' }]);
  const [push, setPush] = useState(null);
  const ready = useRef(false);
  const [loaded, setLoaded] = useState(false); // saved login read from the phone
  const [welcome, setWelcome] = useState(true); // sign-up popup, once per app open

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
    SecureStore.getItemAsync('auth').then((v) => v && setAuth(JSON.parse(v))).finally(() => setLoaded(true));
    SecureStore.getItemAsync('cart').then((v) => { if (v) setCart(JSON.parse(v)); ready.current = true; });
  }, []);

  const saveAuth = (a) => { setAuth(a); return a ? SecureStore.setItemAsync('auth', JSON.stringify(a)) : SecureStore.deleteItemAsync('auth'); };
  const onAuth = (r, then) => {
    saveAuth(r);
    if (r.user.must_reset_password) nav.reset('home', 'profile');
    else if (then === 'cart') nav.reset('home', 'cart');
    else nav.reset('home');
  };
  const onUser = (user) => saveAuth({ ...auth, user });
  const onLogout = (callApi = true) => {
    if (callApi && auth) call('/logout', { method: 'POST', body: { push_token: push } }, auth.token).catch(() => {});
    saveAuth(null); nav.reset('home');
  };
  // An expired or revoked token signs the person out instead of leaving the app half-working.
  const logoutRef = useRef(onLogout);
  logoutRef.current = onLogout;
  useEffect(() => { setUnauthorizedHandler(() => logoutRef.current(false)); }, []);

  const saveCart = (c) => { setCart(c); SecureStore.setItemAsync('cart', JSON.stringify(c)); };
  const cartApi = {
    add: (p, qty, color, size, price) => {
      const key = [p.slug, color, size].join('|');
      saveCart(cart.some((i) => i.key === key)
        ? cart.map((i) => (i.key === key ? { ...i, qty: Math.min(99, i.qty + qty), price } : i))
        : [...cart, { key, slug: p.slug, name: p.name, price, image: p.image, qty, color, size }]);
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

  const Screen = SCREENS[cur.name];
  const isTab = TABS.some(([k]) => k === cur.name);
  const count = cart.reduce((t, i) => t + i.qty, 0);

  return (
    <View style={{ flex: 1 }}>
      <StatusBar barStyle="dark-content" />
      <View style={{ flex: 1 }}>
        <Screen nav={nav} auth={auth} params={cur.params || {}} cart={cart} cartApi={cartApi} onAuth={onAuth} onUser={onUser} onLogout={onLogout} />
      </View>
      <WelcomeSheet
        visible={loaded && !auth && welcome && cur.name === 'home'}
        onClose={() => setWelcome(false)}
        onCreate={(prefill) => { setWelcome(false); nav.go('auth', { mode: 'register', prefill }); }}
        onSignIn={() => { setWelcome(false); nav.go('auth', { mode: 'login' }); }}
        onSocial={(r) => { setWelcome(false); if (r.two_factor) nav.go('auth', { mode: 'login', challenge: r.challenge }); else onAuth(r); }}
      />
      {isTab ? (
        <View style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#e8dccb', paddingBottom: 14, paddingTop: 8 }}>
          {TABS.map(([k, label]) => (
            <Pressable key={k} onPress={() => nav.reset(k)} style={{ flex: 1, alignItems: 'center' }}>
              <Text style={{ color: cur.name === k ? GOLD : INK, fontWeight: cur.name === k ? '800' : '500' }}>{label}{k === 'cart' && count ? ` (${count})` : ''}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
    </View>
  );
}
