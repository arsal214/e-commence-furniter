import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, Image, KeyboardAvoidingView, Linking, Modal, Platform, Pressable, ScrollView, Share, Text, TextInput, View, useWindowDimensions } from 'react-native';
import * as WebBrowser from 'expo-web-browser';
import { SvgUri } from 'react-native-svg';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { interestQuery, loadInterest, noteCategory, noteSearch, noteView } from './interest';
import { SafeAreaView, Back, BG, Btn, Err, StatePicker, GOLD, INK, MAXW, MUTED, NAVY, WEB, card, Stars, Title, call, inputStyle, money, payOrder, usePaged } from './common';

const Screen = ({ children, pad = 16 }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: pad }}>{children}</SafeAreaView>;
const priceText = (p) => `${p.from ? 'From ' : ''}${money(p.price)}`;
const Price = ({ p, style }) => (
  <Text style={style}>{priceText(p)}{p.was_price && !p.from ? <Text style={{ color: MUTED, fontWeight: '400', textDecorationLine: 'line-through' }}>  {p.was_price}</Text> : null}</Text>
);

export const Empty = ({ icon, title, text, label, onPress }) => (
  <View style={{ alignItems: 'center', paddingVertical: 40, paddingHorizontal: 24 }}>
    <View style={{ width: 150, height: 150, borderRadius: 75, backgroundColor: '#FFF7ED', alignItems: 'center', justifyContent: 'center' }}>
      <View style={{ width: 104, height: 104, borderRadius: 52, backgroundColor: '#FFE4D2', alignItems: 'center', justifyContent: 'center' }}>
        <Ionicons name={icon} size={46} color={GOLD} />
      </View>
      <View style={{ position: 'absolute', top: 12, right: 14, width: 14, height: 14, borderRadius: 7, backgroundColor: GOLD, opacity: 0.35 }} />
      <View style={{ position: 'absolute', bottom: 18, left: 10, width: 9, height: 9, borderRadius: 5, backgroundColor: GOLD, opacity: 0.25 }} />
    </View>
    {title ? <Text style={{ color: INK, fontSize: 20, fontWeight: '800', marginTop: 20, textAlign: 'center' }}>{title}</Text> : null}
    <Text style={{ color: MUTED, fontSize: 15, marginTop: title ? 6 : 18, textAlign: 'center', lineHeight: 22 }}>{text}</Text>
    {label ? <View style={{ alignSelf: 'stretch', marginTop: 14 }}><Btn label={label} onPress={onPress} /></View> : null}
  </View>
);
const TONES = { delivered: ['#DCFCE7', '#15803D'], shipped: ['#DBEAFE', '#1D4ED8'], processing: ['#FFEDD5', '#C2410C'], pending: ['#F3F4F6', '#4B5563'], cancelled: ['#FEE2E2', '#B91C1C'] };
export const Pill = ({ text }) => {
  const [bg, fg] = TONES[text] || TONES.pending;
  return <View style={{ backgroundColor: bg, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' }}><Text style={{ color: fg, fontWeight: '700', fontSize: 12, textTransform: 'capitalize' }}>{text}</Text></View>;
};
export const Thumb = ({ uri, size = 72 }) => (uri ? <Image source={{ uri }} style={{ width: size, height: size, borderRadius: 10, backgroundColor: '#F3F4F6' }} /> : <View style={{ width: size, height: size, borderRadius: 10, backgroundColor: '#F3F4F6' }} />);
const Sum = ({ label, value, bold, color }) => (
  <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginTop: 6 }}>
    <Text style={{ color: bold ? INK : MUTED, fontWeight: bold ? '800' : '400', fontSize: bold ? 17 : 14 }}>{label}</Text>
    <Text style={{ color: color || (bold ? GOLD : INK), fontWeight: bold ? '800' : '600', fontSize: bold ? 17 : 14 }}>{value}</Text>
  </View>
);

const CAT_ICONS = [['fashion', 'shirt'], ['cloth', 'shirt'], ['home', 'home'], ['kitchen', 'restaurant'], ['beauty', 'sparkles'], ['health', 'heart'], ['toy', 'game-controller'], ['pet', 'paw'], ['sport', 'basketball'], ['auto', 'car'], ['electronic', 'phone-portrait'], ['phone', 'phone-portrait'], ['computer', 'laptop'], ['jewel', 'diamond'], ['baby', 'happy'], ['light', 'bulb'], ['book', 'book'], ['garden', 'leaf'], ['camera', 'camera'], ['appliance', 'tv'], ['art', 'color-palette'], ['business', 'briefcase'], ['collect', 'ribbon']];
const TINTS = ['#FFF1E8', '#E7EEF5', '#F9E7EC', '#E6F3E3', '#F1E9F7', '#E2F0F8'];
const catIcon = (slug) => (CAT_ICONS.find(([k]) => slug.includes(k)) || [0, 'grid'])[1];

const SectionHead = ({ title, onAll }) => (
  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 18, marginBottom: 10 }}>
    <Text style={{ fontSize: 18, fontWeight: '800', color: INK }}>{title}</Text>
    {onAll ? <Pressable onPress={onAll} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '700' }}>See all ›</Text></Pressable> : null}
  </View>
);

// Admin-managed banners (Admin > Mobile banners): image and title only; tapping opens the banner's link. Default banner until one is added.
const DEFAULT_BANNER = { id: 0, title: 'Welcome to Peyton Ghalib', target_type: 'none' };
function Banners({ banners, width, onOpen }) {
  const list = banners.length ? banners : [DEFAULT_BANNER];
  const [i, setI] = useState(0);
  const ref = useRef(null);
  useEffect(() => {
    if (list.length < 2) return;
    const t = setInterval(() => setI((n) => { const next = (n + 1) % list.length; ref.current?.scrollTo({ x: next * width, animated: true }); return next; }), 4500);
    return () => clearInterval(t);
  }, [list.length, width]);
  return (
    <View>
      <ScrollView ref={ref} horizontal pagingEnabled showsHorizontalScrollIndicator={false} style={{ borderRadius: 16 }}
        onMomentumScrollEnd={(e) => setI(Math.round(e.nativeEvent.contentOffset.x / width))}>
        {list.map((b) => (
          <Pressable key={b.id} onPress={() => onOpen(b)} style={{ width, height: Math.max(150, width * 0.45), backgroundColor: NAVY, overflow: 'hidden', borderRadius: 16 }}>
            {b.image ? <Image source={{ uri: b.image }} style={{ position: 'absolute', width: '100%', height: '100%' }} resizeMode="cover" /> : null}
            <View style={{ flex: 1, padding: 18, justifyContent: 'center', backgroundColor: b.image ? 'rgba(15,23,42,0.45)' : 'transparent' }}>
              <Text numberOfLines={2} style={{ color: '#fff', fontSize: 22, fontWeight: '800', maxWidth: '75%' }}>{b.title}</Text>
            </View>
          </Pressable>
        ))}
      </ScrollView>
      {list.length > 1 ? (
        <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 6, marginTop: 8 }}>
          {list.map((b, n) => <View key={b.id} style={{ width: n === i ? 20 : 7, height: 7, borderRadius: 4, backgroundColor: n === i ? GOLD : '#D1D5DB' }} />)}
        </View>
      ) : null}
    </View>
  );
}

const ProductCard = ({ item, cols, nav }) => (
  <Pressable onPress={() => nav.go('detail', { slug: item.slug })} style={{ ...card, flex: 1 / cols, margin: 6, overflow: 'hidden' }}>
    {item.image ? <Image source={{ uri: item.image }} style={{ aspectRatio: 1, backgroundColor: '#F3F4F6' }} resizeMode="cover" /> : <View style={{ aspectRatio: 1, backgroundColor: '#F3F4F6' }} />}
    <View style={{ padding: 10 }}>
      {item.category ? <Text numberOfLines={1} style={{ color: GOLD, fontSize: 11, fontWeight: '700' }}>{item.category}</Text> : null}
      <Text numberOfLines={2} style={{ color: INK, minHeight: 36, fontSize: 13, lineHeight: 18, marginTop: 2 }}>{item.name}</Text>
      <Price p={item} style={{ color: INK, fontWeight: '800', fontSize: 16, marginTop: 4 }} />
    </View>
  </Pressable>
);

export function Home({ nav, auth, cart = [] }) {
  const [cats, setCats] = useState([]);
  const [banners, setBanners] = useState([]);
  const [q, setQ] = useState('');
  const [dq, setDq] = useState('');
  const count = cart.reduce((t, i) => t + i.qty, 0);
  const winW = Math.min(useWindowDimensions().width, MAXW);
  const cols = Math.max(2, Math.floor(winW / 190)); // 2 on phones, 3-5 on tablets
  useEffect(() => { call('/categories').then(setCats).catch(() => {}); call('/banners').then(setBanners).catch(() => {}); }, []);
  useEffect(() => { const t = setTimeout(() => setDq(q), 300); return () => clearTimeout(t); }, [q]);
  const [ready, setReady] = useState(false); // saved interest is read before the first feed request
  const [seed, setSeed] = useState(() => Math.floor(Math.random() * 1e6)); // a new seed reshuffles the feed
  useEffect(() => { loadInterest().then(() => setReady(true)); }, []);
  useEffect(() => { noteSearch(dq); }, [dq]);
  const openCat = (c) => { noteCategory(c.slug); nav.go('category', { slug: c.slug, name: c.name }); };
  const { items, err, more } = usePaged(ready ? `/products?q=${encodeURIComponent(dq)}&seed=${seed}&${interestQuery()}` : '', auth?.token); // the token lets the server add this user's orders, wishlist and history
  const openBanner = (b) => {
    if (b.target_type === 'product' && b.target) nav.go('detail', { slug: b.target });
    else if (b.target_type === 'category' && b.target) nav.go('category', { slug: b.target, name: cats.find((c) => c.slug === b.target)?.name });
  };

  const header = (
    <View>
      <Banners banners={banners} width={winW - 24} onOpen={openBanner} />
      <SectionHead title="Popular categories" />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 14, paddingVertical: 4, paddingHorizontal: 2 }}>
        {cats.map((c, n) => {
          const on = false;
          return (
            <Pressable key={c.slug} onPress={() => openCat(c)} style={{ width: 88, alignItems: 'center' }}>
              <View style={{ width: 80, height: 80, borderRadius: 22, padding: 3, borderWidth: 2.5, borderColor: on ? GOLD : 'transparent', backgroundColor: '#fff', elevation: on ? 4 : 2, shadowColor: '#111827', shadowOpacity: 0.08, shadowRadius: 6, shadowOffset: { width: 0, height: 2 } }}>
                <View style={{ flex: 1, borderRadius: 17, overflow: 'hidden', backgroundColor: on ? GOLD : TINTS[n % TINTS.length], alignItems: 'center', justifyContent: 'center' }}>
                  {c.image ? <Image source={{ uri: c.image }} style={{ width: '100%', height: '100%' }} resizeMode="cover" /> : <Ionicons name={`${catIcon(c.slug)}-outline`} size={30} color={on ? '#fff' : GOLD} />}
                </View>
              </View>
              <Text numberOfLines={2} style={{ color: on ? GOLD : INK, fontSize: 12, fontWeight: on ? '800' : '600', textAlign: 'center', marginTop: 7, lineHeight: 15 }}>{c.name}</Text>
            </Pressable>
          );
        })}
      </ScrollView>
      {!auth ? (
        <View style={{ ...card, padding: 14, marginTop: 16, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <Text style={{ color: INK, flex: 1, marginRight: 10 }}>Sign in to personalize your experience</Text>
          <Pressable onPress={() => nav.go('auth', { mode: 'login' })} style={{ backgroundColor: GOLD, borderRadius: 20, paddingHorizontal: 16, paddingVertical: 8 }}><Text style={{ color: '#fff', fontWeight: '800' }}>Sign in</Text></Pressable>
        </View>
      ) : null}
      <SectionHead title={dq ? `Results for "${dq}"` : 'Latest products'} />
      <Err>{err}</Err>
    </View>
  );

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <View style={{ backgroundColor: NAVY, paddingHorizontal: 14, paddingTop: 6, paddingBottom: 14 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          <View style={{ width: 40, height: 40, borderRadius: 10, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center' }}>
            <Text style={{ color: '#fff', fontWeight: '800', fontSize: 16 }}>PG</Text>
          </View>
          <View style={{ marginLeft: 10, flex: 1 }}>
            <Text style={{ color: '#fff', fontWeight: '800', fontSize: 18 }}>Peyton Ghalib</Text>
            <Text style={{ color: GOLD, fontWeight: '700', fontSize: 10, letterSpacing: 2 }}>MARKETPLACE</Text>
          </View>
          <Pressable onPress={() => nav.go('wishlist')} accessibilityLabel="Saved" style={{ padding: 6 }}><Ionicons name="heart-outline" size={25} color="#fff" /></Pressable>
          <Pressable onPress={() => nav.go('cart')} accessibilityLabel="Cart" style={{ padding: 6 }}>
            <Ionicons name="cart-outline" size={26} color="#fff" />
            {count ? <View style={{ position: 'absolute', top: 0, right: 0, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 }}><Text style={{ color: '#fff', fontSize: 11, fontWeight: '800' }}>{count}</Text></View> : null}
          </Pressable>
        </View>
        <View style={{ flexDirection: 'row', marginTop: 12, backgroundColor: '#fff', borderRadius: 14, overflow: 'hidden', alignItems: 'center' }}>
          <Ionicons name="search-outline" size={20} color="#9CA3AF" style={{ marginLeft: 14 }} />
          <TextInput value={q} onChangeText={setQ} placeholder="Search products, brands and stores" placeholderTextColor="#9CA3AF" returnKeyType="search" style={{ flex: 1, paddingHorizontal: 10, paddingVertical: 13, fontSize: 15, color: INK }} />
          {q ? <Pressable onPress={() => setQ('')} hitSlop={8} style={{ paddingHorizontal: 14 }}><Ionicons name="close-circle" size={20} color="#9CA3AF" /></Pressable> : null}
        </View>
      </View>
      <FlatList key={cols} contentContainerStyle={{ padding: 12 }} data={items || []} numColumns={cols} keyExtractor={(p) => String(p.id)} ListHeaderComponent={header}
        onEndReached={more} onEndReachedThreshold={0.5} refreshing={false} onRefresh={() => setSeed(Math.floor(Math.random() * 1e6))}
        ListEmptyComponent={items ? <Text style={{ textAlign: 'center', marginTop: 40, color: MUTED }}>No products found</Text> : <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} />}
        renderItem={({ item }) => <ProductCard item={item} cols={cols} nav={nav} />} />
    </SafeAreaView>
  );
}

/** A category: its sub-categories as photo cards (like eBay's "Shop by Category"), then products from it. */
export function CategoryPage({ nav, params, cart = [] }) {
  const { slug } = params;
  const [info, setInfo] = useState(null);
  const [err2, setErr2] = useState('');
  const [seed] = useState(() => Math.floor(Math.random() * 1e6));
  const [ready, setReady] = useState(false);
  const winW = Math.min(useWindowDimensions().width, MAXW);
  const cols = Math.max(2, Math.floor(winW / 190));
  const cardW = Math.min(190, (winW - 36) / 2);
  const count = cart.reduce((t, i) => t + i.qty, 0);
  useEffect(() => { loadInterest().then(() => setReady(true)); noteCategory(slug); }, [slug]);
  useEffect(() => { call(`/categories/${slug}`).then(setInfo).catch((e) => setErr2(e.message)); }, [slug]);
  const { items, err, more } = usePaged(ready ? `/products?category=${slug}&seed=${seed}&${interestQuery()}` : '');
  const title = info?.name || params.name || 'Category';

  const header = (
    <View>
      {info?.children.length ? (
        <>
          <SectionHead title="Shop by category" />
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 12, paddingBottom: 4 }}>
            {info.children.map((c) => (
              <Pressable key={c.slug} onPress={() => nav.go('category', { slug: c.slug, name: c.name })} style={{ width: cardW }}>
                <View style={{ ...card, width: cardW, height: cardW, borderRadius: 20, overflow: 'hidden', alignItems: 'center', justifyContent: 'center', backgroundColor: '#fff' }}>
                  {c.image ? <Image source={{ uri: c.image }} style={{ width: '100%', height: '100%' }} resizeMode="cover" /> : <Ionicons name="grid-outline" size={40} color={GOLD} />}
                </View>
                <Text numberOfLines={2} style={{ color: INK, fontWeight: '600', textAlign: 'center', marginTop: 8, lineHeight: 18 }}>{c.name}</Text>
              </Pressable>
            ))}
          </ScrollView>
        </>
      ) : null}
      <SectionHead title={`Popular in ${title}`} />
      <Err>{err || err2}</Err>
    </View>
  );

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <View style={{ backgroundColor: NAVY, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 10, paddingTop: 4, paddingBottom: 12 }}>
        <Pressable onPress={nav.back} accessibilityLabel="Back" hitSlop={8} style={{ width: 42, height: 42, borderRadius: 21, backgroundColor: 'rgba(255,255,255,0.12)', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="chevron-back" size={24} color="#fff" /></Pressable>
        <Text numberOfLines={1} style={{ flex: 1, color: '#fff', fontWeight: '800', fontSize: 18, marginHorizontal: 12 }}>{title}</Text>
        <Pressable onPress={() => nav.go('cart')} accessibilityLabel="Cart" hitSlop={8} style={{ width: 42, height: 42, borderRadius: 21, backgroundColor: 'rgba(255,255,255,0.12)', alignItems: 'center', justifyContent: 'center' }}>
          <Ionicons name="cart-outline" size={22} color="#fff" />
          {count ? <View style={{ position: 'absolute', top: 2, right: 2, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 }}><Text style={{ color: '#fff', fontSize: 10, fontWeight: '800' }}>{count}</Text></View> : null}
        </Pressable>
      </View>
      <FlatList key={cols} contentContainerStyle={{ padding: 12 }} data={items || []} numColumns={cols} keyExtractor={(p) => String(p.id)} ListHeaderComponent={header}
        onEndReached={more} onEndReachedThreshold={0.5}
        ListEmptyComponent={items ? <Empty icon="search-outline" title="No products yet" text="Nothing has been listed here yet. Check back soon." /> : <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} />}
        renderItem={({ item }) => <ProductCard item={item} cols={cols} nav={nav} />} />
    </SafeAreaView>
  );
}

const Chips = ({ label, options, value, onPick }) => (
  <View style={{ marginTop: 12 }}>
    <Text style={{ color: INK, fontWeight: '700' }}>{label}{value ? `: ${value}` : ''}</Text>
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 6 }} contentContainerStyle={{ gap: 8 }}>
      {options.map((o) => (
        <Pressable key={o} onPress={() => onPick(o)} style={{ paddingHorizontal: 14, paddingVertical: 8, borderRadius: 20, backgroundColor: value === o ? GOLD : '#fff', borderWidth: 1, borderColor: GOLD }}>
          <Text style={{ color: value === o ? '#fff' : INK }}>{o}</Text>
        </Pressable>
      ))}
    </ScrollView>
  </View>
);

// Same logos as the website footer's "We accept" row.
const PAY_LOGOS = ['cards/visa', 'cards/mastercard', 'cards/american-express', 'cards/discover', 'cards/maestro', 'cards/diners', 'cards/jcb', 'cards/unionpay', 'wallets/apple-pay', 'wallets/google-pay'];
const timeLeft = (iso) => {
  const m = Math.floor((new Date(iso) - Date.now()) / 60000);
  if (m <= 0) return 'Ended';
  const d = Math.floor(m / 1440), h = Math.floor((m % 1440) / 60);
  return d ? `${d}d ${h}h left` : h ? `${h}h ${m % 60}m left` : `${m % 60}m left`;
};
/** A light bottom sheet for short forms (bid, offer). */
function Sheet({ visible, title, onClose, children }) {
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, backgroundColor: 'rgba(17,24,39,0.45)' }}>
        <Pressable style={{ flex: 1 }} onPress={onClose} accessibilityLabel="Close" />
        <View style={{ backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, padding: 20, paddingBottom: 28, width: '100%', maxWidth: 560, alignSelf: 'center' }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: INK }}>{title}</Text>
            <Pressable onPress={onClose} hitSlop={8} style={{ width: 36, height: 36, borderRadius: 18, backgroundColor: '#F3F4F6', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="close" size={20} color={INK} /></Pressable>
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" bounces={false}>{children}</ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
const Sec = ({ title, children, action }) => (
  <View style={{ ...card, padding: 16, marginTop: 12 }}>
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
      <Text style={{ fontSize: 17, fontWeight: '800', color: INK }}>{title}</Text>{action}
    </View>
    {children}
  </View>
);
const KV = ({ k, v }) => (
  <View style={{ flexDirection: 'row', marginTop: 10 }}>
    <Text style={{ width: 120, color: MUTED }}>{k}</Text><Text style={{ flex: 1, color: INK, fontWeight: '600' }}>{v}</Text>
  </View>
);
const Avatar = ({ name, size = 44 }) => (
  <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: '#FFE4D2', alignItems: 'center', justifyContent: 'center' }}>
    <Text style={{ color: GOLD, fontWeight: '900', fontSize: size * 0.42 }}>{(name || '?').trim().charAt(0).toUpperCase()}</Text>
  </View>
);

export function Detail({ nav, auth, params, cart = [], cartApi, askLogin }) {
  const { slug } = params;
  const win = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const W = Math.min(win.width, 720);
  const gal = useRef(null);
  const [pic, setPic] = useState(0);
  const [preview, setPreview] = useState(false); // full-screen image viewer
  const [more, setMore] = useState(false); // description expanded
  const [p, setP] = useState(null);
  const [qty, setQty] = useState(1);
  const [color, setColor] = useState(null);
  const [size, setSize] = useState(null);
  const [live, setLive] = useState(null); // { price, stock } for the chosen options
  const [err, setErr] = useState('');
  const [rate, setRate] = useState({ rating: 0, comment: '' });
  const [photos, setPhotos] = useState([]);
  const [msg, setMsg] = useState('');
  const [sheet, setSheet] = useState(null); // 'bid' | 'offer'
  const [form, setForm] = useState({ amount: '', qty: '1', message: '' });
  const [sErr, setSErr] = useState('');
  const [sBusy, setSBusy] = useState(false);
  const [banner, setBanner] = useState(''); // result of the last bid / offer

  const load = () => call(`/products/${slug}`, {}, auth?.token).then((r) => {
    setP(r); noteView(slug);
    if (r.my_review) setRate({ rating: r.my_review.rating, comment: r.my_review.comment || '' });
  }).catch((e) => setErr(e.message));
  useEffect(() => { load(); }, [slug]);

  const needs = p && ((p.colors.length && !color) || (p.sizes.length && !size));
  useEffect(() => {
    if (!p || needs) return setLive(null);
    call(`/products/${slug}/quote?color=${encodeURIComponent(color || '')}&size=${encodeURIComponent(size || '')}`).then(setLive).catch(() => {});
  }, [p, color, size]);

  // Anything that needs an account opens the sign-up / sign-in popup instead of leaving the product.
  const heart = async () => {
    if (!auth) return askLogin();
    const r = await call(`/wishlist/${slug}`, { method: 'POST' }, auth.token).catch((e) => setErr(e.message));
    if (r) setP({ ...p, wishlisted: r.wishlisted });
  };
  const messageSeller = () => (auth ? nav.go('thread', { seller: p.seller.slug, name: p.seller.name }) : askLogin());
  const openSheet = (kind) => {
    if (!auth) return askLogin();
    setSErr(''); setForm({ amount: kind === 'bid' ? String(p.bid.min.toFixed(2)) : '', qty: '1', message: '' });
    setSheet(kind);
  };
  const submitSheet = async () => {
    setSBusy(true); setSErr('');
    try {
      const r = sheet === 'bid'
        ? await call(`/products/${slug}/bid`, { method: 'POST', body: { max_amount: form.amount } }, auth.token)
        : await call(`/products/${slug}/offer`, { method: 'POST', body: { amount: form.amount, qty: Number(form.qty) || 1, message: form.message } }, auth.token);
      setSheet(null); setBanner(r.message); load();
    } catch (e) { setSErr(e.message); load(); } finally { setSBusy(false); }
  };
  const answer = async (action) => {
    try { const r = await call(`/offers/${p.my_offer.id}`, { method: 'POST', body: { action } }, auth.token); setBanner(r.message); } catch (e) { setBanner(e.message); }
    load();
  };
  const buyOffer = () => { const o = p.my_offer; cartApi.add(p, o.qty, null, null, o.price, o.id); nav.go('cart'); };
  const share = () => Share.share({ message: `${p.name}\n${p.url}`, url: p.url }).catch(() => {});

  const pickPhotos = async () => {
    const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: 3, quality: 0.8 });
    if (!r.canceled) setPhotos(r.assets.slice(0, 3));
  };
  const submitReview = async () => {
    if (!auth) return askLogin();
    if (!rate.rating) return setMsg('Pick a star rating first.');
    try {
      const body = new FormData();
      body.append('rating', String(rate.rating));
      if (rate.comment) body.append('comment', rate.comment);
      photos.forEach((a, i) => body.append('photos[]', { uri: a.uri, name: `photo${i}.jpg`, type: a.mimeType || 'image/jpeg' }));
      await call(`/products/${slug}/reviews`, { method: 'POST', body }, auth.token);
      setMsg('Thanks! Your review is saved.'); setPhotos([]); load();
    } catch (e) { setMsg(e.message); }
  };
  const goPic = (i) => { setPic(i); gal.current?.scrollTo({ x: i * W, animated: true }); };

  if (!p) return <Screen>{err ? <Err>{err}</Err> : <ActivityIndicator color={GOLD} />}<Back onPress={nav.back} /></Screen>;
  const pics = p.images?.length ? p.images : p.image ? [p.image] : [];
  const price = live ? live.price : p.price;
  const soldOut = live && live.stock < 1;
  const missing = [p.colors.length && !color && 'colour', p.sizes.length && !size && 'size'].filter(Boolean);
  const cartCount = cart.reduce((t, i) => t + i.qty, 0);
  const facts = [['Condition', p.condition], ['Brand', p.brand], ...p.specs.slice(0, 1).map((s) => [s.label, s.value])].filter(([, v]) => v);
  const round = { width: 42, height: 42, borderRadius: 21, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center', elevation: 3 };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ alignItems: 'center' }}>
        <View style={{ width: W }}>
          <View>
            <ScrollView ref={gal} horizontal pagingEnabled showsHorizontalScrollIndicator={false} onMomentumScrollEnd={(e) => setPic(Math.round(e.nativeEvent.contentOffset.x / W))}>
              {pics.map((u) => (
                <Pressable key={u} onPress={() => setPreview(true)} accessibilityLabel="View image full screen">
                  <Image source={{ uri: u }} style={{ width: W, height: W * 0.95, backgroundColor: '#fff' }} resizeMode="contain" />
                </Pressable>
              ))}
            </ScrollView>
            <View style={{ position: 'absolute', top: 12, left: 12, right: 12, flexDirection: 'row', justifyContent: 'space-between' }}>
              <Pressable onPress={nav.back} accessibilityLabel="Back" style={round}><Ionicons name="chevron-back" size={24} color={INK} /></Pressable>
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <Pressable onPress={share} accessibilityLabel="Share" style={round}><Ionicons name="share-outline" size={22} color={INK} /></Pressable>
                <Pressable onPress={() => nav.go('cart')} accessibilityLabel="Cart" style={round}>
                  <Ionicons name="cart-outline" size={22} color={INK} />
                  {cartCount ? <View style={{ position: 'absolute', top: -2, right: -2, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 }}><Text style={{ color: '#fff', fontSize: 10, fontWeight: '800' }}>{cartCount}</Text></View> : null}
                </Pressable>
              </View>
            </View>
            {pics.length > 1 ? <View style={{ position: 'absolute', bottom: 10, right: 12, backgroundColor: 'rgba(17,24,39,0.7)', borderRadius: 12, paddingHorizontal: 10, paddingVertical: 4 }}><Text style={{ color: '#fff', fontSize: 12, fontWeight: '700' }}>{pic + 1} / {pics.length}</Text></View> : null}
          </View>
          {pics.length > 1 ? (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, padding: 12 }}>
              {pics.map((u, i) => (
                <Pressable key={u} onPress={() => goPic(i)} style={{ width: 62, height: 62, borderRadius: 10, borderWidth: 2, borderColor: i === pic ? GOLD : '#E5E7EB', backgroundColor: '#fff', overflow: 'hidden' }}>
                  <Image source={{ uri: u }} style={{ width: '100%', height: '100%' }} resizeMode="cover" />
                </Pressable>
              ))}
            </ScrollView>
          ) : null}

          <View style={{ padding: 16, paddingTop: 8 }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: INK, lineHeight: 26 }}>{p.name}</Text>
            {p.review_count ? <Text style={{ color: INK, marginTop: 4 }}><Stars n={p.rating} /> {p.rating} ({p.review_count})</Text> : null}

            {p.seller ? (
              <View style={{ ...card, flexDirection: 'row', alignItems: 'center', padding: 12, marginTop: 12 }}>
                <Avatar name={p.seller.name} />
                <View style={{ flex: 1, marginHorizontal: 12 }}>
                  <Text numberOfLines={1} style={{ color: INK, fontWeight: '800', textDecorationLine: 'underline' }}>{p.seller.name}</Text>
                  {p.seller.items ? <Text style={{ color: MUTED, fontSize: 12 }}>{p.seller.items} items</Text> : null}
                </View>
                <Pressable onPress={messageSeller} style={{ borderWidth: 1.5, borderColor: GOLD, borderRadius: 20, paddingHorizontal: 16, paddingVertical: 8 }}><Text style={{ color: GOLD, fontWeight: '800' }}>Message</Text></Pressable>
              </View>
            ) : null}

            <View style={{ flexDirection: 'row', alignItems: 'baseline', flexWrap: 'wrap', marginTop: 14 }}>
              <Price p={live ? { ...p, price, from: false, was_price: null } : { ...p, was_price: p.colors.length || p.sizes.length ? null : p.was_price }} style={{ fontSize: 28, color: INK, fontWeight: '900' }} />
              <Text style={{ color: MUTED, marginLeft: 8 }}>{p.shipping_cost ? `+ ${money(p.shipping_cost)} shipping` : 'Shipping calculated at checkout'}</Text>
            </View>
            {p.auction && p.bid ? (
              <View style={{ marginTop: 4 }}>
                <Text style={{ color: GOLD, fontWeight: '800' }}>{p.bid.live ? `Current bid · ${p.bid.bids} bid${p.bid.bids === 1 ? '' : 's'} · ${timeLeft(p.auction_ends_at)}` : 'This auction has ended'}</Text>
                {p.bid.my_max ? <Text style={{ color: p.bid.leading ? '#15803D' : '#B91C1C', fontWeight: '700', marginTop: 2 }}>{p.bid.leading ? `You're the highest bidder (your max ${money(p.bid.my_max)})` : `You were outbid (your max ${money(p.bid.my_max)})`}</Text> : null}
              </View>
            ) : null}
            {banner ? <View style={{ backgroundColor: '#FFF1E8', borderRadius: 10, padding: 10, marginTop: 10, flexDirection: 'row', gap: 8, alignItems: 'center' }}><Ionicons name="information-circle-outline" size={20} color={GOLD} /><Text style={{ flex: 1, color: INK }}>{banner}</Text></View> : null}

            {facts.length ? (
              <View style={{ flexDirection: 'row', marginTop: 14 }}>
                {facts.map(([k, v], i) => (
                  <View key={k} style={{ flex: 1, paddingLeft: i ? 12 : 0, borderLeftWidth: i ? 1 : 0, borderLeftColor: '#E5E7EB', marginLeft: i ? 12 : 0 }}>
                    <Text style={{ color: MUTED, fontSize: 12 }}>{k}</Text><Text numberOfLines={2} style={{ color: INK, fontWeight: '700', marginTop: 2 }}>{v}</Text>
                  </View>
                ))}
              </View>
            ) : null}

            {needs ? (
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#FFF1E8', borderRadius: 10, padding: 10, marginTop: 14 }}>
                <Ionicons name="information-circle-outline" size={20} color={GOLD} />
                <Text style={{ color: INK, flex: 1 }}>Please select {missing.map((m) => `a ${m}`).join(' and ')} below.</Text>
              </View>
            ) : null}
            {p.colors.length ? <Chips label="Colour" options={p.colors} value={color} onPick={setColor} /> : null}
            {p.sizes.length ? <Chips label="Size" options={p.sizes} value={size} onPick={setSize} /> : null}
            {live ? <Text style={{ color: soldOut ? 'crimson' : '#15803D', fontWeight: '700', marginTop: 10 }}>{soldOut ? 'Out of stock' : live.stock <= 5 ? `Only ${live.stock} left` : 'In stock'}</Text> : null}

            <Pressable onPress={heart} style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, minHeight: 48, borderRadius: 12, borderWidth: 1.5, borderColor: GOLD, marginTop: 14, backgroundColor: p.wishlisted ? '#FFF1E8' : '#fff' }}>
              <Ionicons name={p.wishlisted ? 'heart' : 'heart-outline'} size={20} color={GOLD} />
              <Text style={{ color: GOLD, fontWeight: '800' }}>{p.wishlisted ? 'Saved to watchlist' : 'Add to watchlist'}</Text>
            </Pressable>
            {p.my_offer ? (
              <View style={{ ...card, padding: 14, marginTop: 12, borderColor: GOLD }}>
                <Text style={{ color: INK, fontWeight: '800' }}>{p.my_offer.from_seller ? 'Your price' : 'Your offer'}: {money(p.my_offer.counter ?? p.my_offer.amount)}{p.my_offer.qty > 1 ? ` × ${p.my_offer.qty}` : ''}</Text>
                {p.my_offer.status === 'pending' ? (<><Text style={{ color: MUTED, marginTop: 4 }}>Waiting for the seller. {timeLeft(p.my_offer.expires_at)} to reply.</Text><Btn label="Withdraw offer" solid={false} onPress={() => answer('withdraw')} /></>) : null}
                {p.my_offer.status === 'countered' ? (<>
                  <Text style={{ color: MUTED, marginTop: 4 }}>The seller countered at <Text style={{ color: GOLD, fontWeight: '800' }}>{money(p.my_offer.counter)}</Text>.{p.my_offer.note ? ` "${p.my_offer.note}"` : ''}</Text>
                  <View style={{ flexDirection: 'row', gap: 10 }}><View style={{ flex: 1 }}><Btn label="Decline" solid={false} onPress={() => answer('decline')} /></View><View style={{ flex: 1 }}><Btn label="Accept" onPress={() => answer('accept')} /></View></View>
                </>) : null}
                {p.my_offer.status === 'accepted' ? (<>
                  <Text style={{ color: '#15803D', fontWeight: '700', marginTop: 4 }}>{p.my_offer.from_seller ? 'This price is yours' : 'Offer accepted'}. Buy within {timeLeft(p.my_offer.expires_at).replace(' left', '')}.</Text>
                  <Btn label={`Buy now at ${money(p.my_offer.price)}`} onPress={buyOffer} />
                </>) : null}
                {p.my_offer.status === 'declined' ? <Text style={{ color: '#B91C1C', marginTop: 4 }}>The seller declined this offer.{p.my_offer.note ? ` ${p.my_offer.note}` : ''}</Text> : null}
              </View>
            ) : null}
            {p.accepts_offers && !p.my_offer?.status?.match(/pending|countered|accepted/) ? <Btn label="Make offer" solid={false} onPress={() => openSheet('offer')} /> : null}
            {p.watching > 0 ? (
              <View style={{ ...card, flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, marginTop: 12 }}>
                <View style={{ width: 38, height: 38, borderRadius: 19, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="flash" size={20} color={GOLD} /></View>
                <Text style={{ flex: 1, color: INK }}><Text style={{ fontWeight: '800' }}>People want this.</Text> {p.watching} {p.watching === 1 ? 'person is' : 'people are'} watching this.</Text>
              </View>
            ) : null}

            {p.condition || p.brand || p.sku || p.specs.length ? (
              <Sec title="Item specifics">
                {p.condition ? <KV k="Condition" v={p.condition} /> : null}
                {p.brand ? <KV k="Brand" v={p.brand} /> : null}
                {p.sku ? <KV k="Item number" v={p.sku} /> : null}
                {p.specs.map((s) => <KV key={s.label} k={s.label} v={s.value} />)}
              </Sec>
            ) : null}

            {p.description ? (
              <Sec title="Item description from the seller">
                <Text numberOfLines={more ? undefined : 4} style={{ color: INK, lineHeight: 21, marginTop: 8 }}>{p.description}</Text>
                {p.description.length > 180 ? <Pressable onPress={() => setMore(!more)} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '800', marginTop: 8 }}>{more ? 'Read less' : 'Read more'}</Text></Pressable> : null}
              </Sec>
            ) : null}

            <Sec title="Shop with confidence">
              <View style={{ flexDirection: 'row', gap: 12, marginTop: 10, alignItems: 'center' }}>
                <Ionicons name="shield-checkmark-outline" size={30} color={GOLD} />
                <View style={{ flex: 1 }}><Text style={{ color: INK, fontWeight: '700' }}>Buyer Protection</Text><Text style={{ color: MUTED, marginTop: 2, lineHeight: 19 }}>Your purchase is covered if it doesn't arrive or isn't as described.</Text></View>
              </View>
            </Sec>

            {p.related.length ? (
              <View style={{ marginTop: 18 }}>
                <Text style={{ fontSize: 17, fontWeight: '800', color: INK, marginBottom: 10 }}>More like this</Text>
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 12 }}>
                  {p.related.map((r) => (
                    <Pressable key={r.id} onPress={() => nav.go('detail', { slug: r.slug })} style={{ ...card, width: 150, overflow: 'hidden' }}>
                      {r.image ? <Image source={{ uri: r.image }} style={{ width: 150, height: 150, backgroundColor: '#F3F4F6' }} resizeMode="cover" /> : <View style={{ width: 150, height: 150, backgroundColor: '#F3F4F6' }} />}
                      <View style={{ padding: 10 }}>
                        <Text numberOfLines={2} style={{ color: INK, fontSize: 13, lineHeight: 17, minHeight: 34 }}>{r.name}</Text>
                        <Price p={r} style={{ color: INK, fontWeight: '800', marginTop: 4 }} />
                      </View>
                    </Pressable>
                  ))}
                </ScrollView>
              </View>
            ) : null}

            <Sec title="Shipping and policies">
              <KV k="Shipping" v={p.shipping_cost ? money(p.shipping_cost) : 'Calculated at checkout'} />
              {p.seller?.handling_days ? <KV k="Handling" v={`Ships within ${p.seller.handling_days} business day${p.seller.handling_days > 1 ? 's' : ''}`} /> : null}
              <KV k="Returns" v={p.seller?.return_days ? `${p.seller.return_days}-day returns` : 'See return policy'} />
              {p.warranty ? <KV k="Warranty" v={p.warranty} /> : null}
              <Pressable onPress={() => WebBrowser.openBrowserAsync(`${WEB}/return-policy`)} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '800', marginTop: 12 }}>Return policy ›</Text></Pressable>
            </Sec>

            <Sec title="Payments">
              <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 }}>
                {PAY_LOGOS.map((k) => (
                  <View key={k} style={{ width: 58, height: 38, borderRadius: 8, borderWidth: 1, borderColor: '#E5E7EB', backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }}>
                    <SvgUri uri={`https://cdn.jsdelivr.net/gh/datatrans/payment-logos@master/assets/${k}.svg`} width={46} height={28} />
                  </View>
                ))}
              </View>
              <Text style={{ color: MUTED, fontSize: 12, marginTop: 10 }}>Secure checkout.</Text>
            </Sec>

            {p.seller ? (
              <Sec title="About this seller">
                <View style={{ flexDirection: 'row', alignItems: 'center', marginTop: 12 }}>
                  <Avatar name={p.seller.name} size={52} />
                  <View style={{ flex: 1, marginLeft: 12 }}>
                    <Text style={{ color: INK, fontWeight: '800', fontSize: 16 }}>{p.seller.name}</Text>
                    {p.seller.joined ? <Text style={{ color: MUTED, marginTop: 2 }}>Joined {p.seller.joined}</Text> : null}
                    {p.seller.items ? <Text style={{ color: MUTED }}>{p.seller.items} items for sale</Text> : null}
                  </View>
                </View>
                <Btn label="Message seller" solid={false} onPress={messageSeller} />
              </Sec>
            ) : null}

            <Sec title={`Reviews${p.review_count ? ` (${p.review_count})` : ''}`}>
              {p.reviews.length ? p.reviews.map((r, i) => (
                <View key={i} style={{ borderTopWidth: i ? 1 : 0, borderTopColor: '#F3F4F6', paddingTop: i ? 12 : 4, marginTop: 10 }}>
                  <Text style={{ color: INK, fontWeight: '700' }}>{r.name} {r.verified ? <Text style={{ color: '#15803D', fontWeight: '600' }}>· Verified purchase</Text> : null}</Text>
                  <Stars n={r.rating} />
                  {r.comment ? <Text style={{ color: INK, marginTop: 2, lineHeight: 20 }}>{r.comment}</Text> : null}
                  {r.photos.length ? <ScrollView horizontal style={{ marginTop: 6 }} contentContainerStyle={{ gap: 6 }}>{r.photos.map((u) => <Image key={u} source={{ uri: u }} style={{ width: 70, height: 70, borderRadius: 6 }} />)}</ScrollView> : null}
                  {r.reply ? <Text style={{ color: MUTED, marginTop: 4 }}>Seller: {r.reply}</Text> : null}
                  {auth && r.id ? <Pressable hitSlop={8} onPress={() => Alert.alert('Report this review?', 'Our team will take a look.', [{ text: 'Cancel', style: 'cancel' }, { text: 'Report', style: 'destructive', onPress: () => call(`/reviews/${r.id}/report`, { method: 'POST', body: { reason: 'Reported from the app' } }, auth.token).then(() => Alert.alert('Thanks', 'We will look into it.')).catch((e) => Alert.alert('Could not report', e.message)) }])}><Text style={{ color: '#9CA3AF', fontSize: 12, marginTop: 6 }}>Report</Text></Pressable> : null}
                  <Text style={{ color: '#9CA3AF', fontSize: 11, marginTop: 2 }}>{r.date}</Text>
                </View>
              )) : <Text style={{ color: MUTED, marginTop: 8 }}>No reviews yet.</Text>}

              <Text style={{ fontSize: 16, fontWeight: '700', color: INK, marginTop: 20 }}>{p.my_review ? 'Edit your review' : 'Write a review'}</Text>
              <View style={{ flexDirection: 'row', gap: 6, marginTop: 6 }}>
                {[1, 2, 3, 4, 5].map((n) => <Pressable key={n} onPress={() => (auth ? setRate({ ...rate, rating: n }) : askLogin())}><Text style={{ fontSize: 30, color: GOLD }}>{n <= rate.rating ? '★' : '☆'}</Text></Pressable>)}
              </View>
              <TextInput value={rate.comment} onChangeText={(t) => setRate({ ...rate, comment: t })} onFocus={() => { if (!auth) askLogin(); }} placeholder="Share your experience (optional)" placeholderTextColor="#9CA3AF" multiline maxLength={1000} style={{ ...inputStyle, minHeight: 70 }} />
              <Pressable onPress={pickPhotos}><Text style={{ color: GOLD, marginTop: 10, fontWeight: '700' }}>{photos.length ? `${photos.length} photo(s) chosen - change` : '+ Add photos (up to 3)'}</Text></Pressable>
              {photos.length ? <ScrollView horizontal style={{ marginTop: 6 }} contentContainerStyle={{ gap: 6 }}>{photos.map((a) => <Image key={a.uri} source={{ uri: a.uri }} style={{ width: 70, height: 70, borderRadius: 6 }} />)}</ScrollView> : null}
              {msg ? <Text style={{ color: INK, marginTop: 6 }}>{msg}</Text> : null}
              <Btn label={auth ? 'Submit review' : 'Sign in to review'} solid={false} onPress={submitReview} />
            </Sec>
          </View>
        </View>
      </ScrollView>

      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB' }}>
        {p.auction ? (
          <View style={{ flex: 1 }}>
            {p.my_offer?.status === 'accepted' ? <Btn label={`Buy now at ${money(p.my_offer.price)}`} onPress={buyOffer} />
              : <Btn label={p.bid?.live ? (p.bid.leading ? 'Raise your bid' : 'Place bid') : 'Auction ended'} disabled={!p.bid?.live} onPress={() => openSheet('bid')} />}
          </View>
        ) : (
          <>
            <View style={{ flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: '#E5E7EB', borderRadius: 12 }}>
              <Pressable onPress={() => setQty(Math.max(1, qty - 1))} hitSlop={6} style={{ width: 40, height: 48, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="remove" size={20} color={GOLD} /></Pressable>
              <Text style={{ fontSize: 16, fontWeight: '700', minWidth: 22, textAlign: 'center', color: INK }}>{qty}</Text>
              <Pressable onPress={() => setQty(Math.min(99, qty + 1))} hitSlop={6} style={{ width: 40, height: 48, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="add" size={20} color={GOLD} /></Pressable>
            </View>
            <View style={{ flex: 1 }}>
              <Btn label={needs ? `Select ${missing.join(' & ')}` : soldOut ? 'Out of stock' : 'Add to cart'} disabled={needs || soldOut}
                onPress={() => { cartApi.add(p, qty, color, size, price); nav.go('cart'); }} />
            </View>
          </>
        )}
      </View>

      <Sheet visible={sheet === 'bid'} title="Place a bid" onClose={() => setSheet(null)}>
        {p.bid ? <>
          <Text style={{ color: MUTED, marginTop: 10 }}>Current bid <Text style={{ color: INK, fontWeight: '800' }}>{money(p.bid.price)}</Text> · minimum next bid <Text style={{ color: GOLD, fontWeight: '800' }}>{money(p.bid.min)}</Text></Text>
          <Text style={{ color: INK, fontWeight: '700', marginTop: 14 }}>Your maximum bid</Text>
          <TextInput value={form.amount} onChangeText={(v) => setForm({ ...form, amount: v })} keyboardType="decimal-pad" placeholder="0.00" placeholderTextColor="#9CA3AF" style={{ ...inputStyle, fontSize: 20, fontWeight: '800' }} />
          <Text style={{ color: MUTED, fontSize: 12, marginTop: 6, lineHeight: 17 }}>We bid for you, just enough to stay ahead, up to your maximum. If you win, you pay the winning price, not your maximum.</Text>
          <Err>{sErr}</Err>
          <Btn label={sBusy ? 'Placing bid...' : 'Place bid'} disabled={sBusy} onPress={submitSheet} />
        </> : null}
      </Sheet>
      <Sheet visible={sheet === 'offer'} title="Make an offer" onClose={() => setSheet(null)}>
        <Text style={{ color: MUTED, marginTop: 10 }}>Listed at <Text style={{ color: INK, fontWeight: '800' }}>{money(p.price)}</Text>. Offer less and the seller can accept, decline or counter.</Text>
        <Text style={{ color: INK, fontWeight: '700', marginTop: 14 }}>Your offer (each)</Text>
        <TextInput value={form.amount} onChangeText={(v) => setForm({ ...form, amount: v })} keyboardType="decimal-pad" placeholder="0.00" placeholderTextColor="#9CA3AF" style={{ ...inputStyle, fontSize: 20, fontWeight: '800' }} />
        {p.stock > 1 ? <><Text style={{ color: INK, fontWeight: '700', marginTop: 12 }}>Quantity</Text><TextInput value={form.qty} onChangeText={(v) => setForm({ ...form, qty: v.replace(/\D/g, '') })} keyboardType="number-pad" style={inputStyle} /></> : null}
        <TextInput value={form.message} onChangeText={(v) => setForm({ ...form, message: v })} placeholder="Add a message (optional)" placeholderTextColor="#9CA3AF" multiline maxLength={500} style={{ ...inputStyle, minHeight: 64 }} />
        <Err>{sErr}</Err>
        <Btn label={sBusy ? 'Sending...' : 'Send offer'} disabled={sBusy} onPress={submitSheet} />
      </Sheet>

      <Modal visible={preview} animationType="fade" onRequestClose={() => setPreview(false)} statusBarTranslucent>
        <View style={{ flex: 1, backgroundColor: '#000' }}>
          <ScrollView horizontal pagingEnabled showsHorizontalScrollIndicator={false} contentOffset={{ x: pic * win.width, y: 0 }} onMomentumScrollEnd={(e) => setPic(Math.round(e.nativeEvent.contentOffset.x / win.width))}>
            {pics.map((u) => (
              <ScrollView key={u} maximumZoomScale={4} minimumZoomScale={1} centerContent showsHorizontalScrollIndicator={false} showsVerticalScrollIndicator={false} contentContainerStyle={{ width: win.width, height: win.height, justifyContent: 'center' }}>
                <Pressable onPress={() => setPreview(false)}><Image source={{ uri: u }} style={{ width: win.width, height: win.height * 0.8 }} resizeMode="contain" /></Pressable>
              </ScrollView>
            ))}
          </ScrollView>
          <Pressable onPress={() => setPreview(false)} accessibilityLabel="Close preview" style={{ position: 'absolute', top: insets.top + 10, left: 14, width: 42, height: 42, borderRadius: 21, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' }}>
            <Ionicons name="close" size={24} color="#fff" />
          </Pressable>
          {pics.length > 1 ? <Text style={{ position: 'absolute', top: insets.top + 20, alignSelf: 'center', color: '#fff', fontWeight: '700' }}>{pic + 1} / {pics.length}</Text> : null}
        </View>
      </Modal>
    </SafeAreaView>
  );
}

export function Cart({ nav, auth, cart, cartApi }) {
  const [code, setCode] = useState('');
  const [coupon, setCoupon] = useState(null); // { code, discount }
  const [err, setErr] = useState('');
  const subtotal = cart.reduce((t, i) => t + i.price * i.qty, 0);
  const lines = cart.filter((i) => !i.offer_id).map((i) => ({ slug: i.slug, qty: i.qty, color: i.color, size: i.size })); // offer lines are already at their agreed price

  const apply = async () => {
    setErr('');
    try { const r = await call('/coupon', { method: 'POST', body: { code, items: lines } }, auth.token); setCoupon({ code, discount: r.discount }); } catch (e) { setCoupon(null); setErr(e.message); }
  };
  // The discount depends on the cart, so a changed cart means the code is checked again at checkout.
  useEffect(() => { setCoupon(null); }, [cart.length, subtotal]);

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <Text style={{ fontSize: 26, fontWeight: '800', color: INK, padding: 16, paddingBottom: 4 }}>Your cart</Text>
      <FlatList data={cart} keyExtractor={(i) => i.key} contentContainerStyle={{ padding: 16, paddingTop: 8 }}
        ListEmptyComponent={<Empty icon="cart-outline" title="Your cart is empty" text="Browse products and add your favourites here. They will wait for you." label="Start shopping" onPress={() => nav.reset('home')} />}
        renderItem={({ item }) => (
          <View style={{ ...card, flexDirection: 'row', padding: 12, marginBottom: 10 }}>
            <Thumb uri={item.image} />
            <View style={{ flex: 1, marginLeft: 12 }}>
              <Text numberOfLines={2} style={{ color: INK, fontWeight: '600', lineHeight: 19 }}>{item.name}</Text>
              {item.color || item.size ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>{[item.color, item.size].filter(Boolean).join(' / ')}</Text> : null}
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 8 }}>
                <Text style={{ color: GOLD, fontWeight: '800', fontSize: 16 }}>{money(item.price * item.qty)}</Text>
                {item.offer_id ? <View style={{ backgroundColor: '#DCFCE7', borderRadius: 20, paddingHorizontal: 10, paddingVertical: 5 }}><Text style={{ color: '#15803D', fontWeight: '700', fontSize: 12 }}>Offer price · Qty {item.qty}</Text></View> : (
                <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: '#F3F4F6', borderRadius: 20 }}>
                  <Pressable onPress={() => cartApi.setQty(item.key, item.qty - 1)} hitSlop={8} style={{ width: 34, height: 34, alignItems: 'center', justifyContent: 'center' }}>
                    <Ionicons name={item.qty > 1 ? 'remove' : 'trash-outline'} size={18} color={item.qty > 1 ? GOLD : '#B91C1C'} />
                  </Pressable>
                  <Text style={{ minWidth: 20, textAlign: 'center', fontWeight: '700', color: INK }}>{item.qty}</Text>
                  <Pressable onPress={() => cartApi.setQty(item.key, item.qty + 1)} hitSlop={8} style={{ width: 34, height: 34, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="add" size={18} color={GOLD} /></Pressable>
                </View>)}
              </View>
            </View>
          </View>
        )} />
      {cart.length > 0 && (
        <View style={{ ...card, borderRadius: 0, borderTopLeftRadius: 20, borderTopRightRadius: 20, padding: 16 }}>
          {auth ? (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <TextInput value={code} onChangeText={setCode} autoCapitalize="characters" placeholder="Coupon code" placeholderTextColor="#9CA3AF" style={{ ...inputStyle, flex: 1, marginTop: 0 }} />
              <Pressable onPress={apply} style={{ justifyContent: 'center', paddingHorizontal: 16, borderRadius: 12, backgroundColor: NAVY }}><Text style={{ color: '#fff', fontWeight: '700' }}>Apply</Text></Pressable>
            </View>
          ) : null}
          <Err>{err}</Err>
          {coupon ? <Sum label={`Coupon ${coupon.code}`} value={`-${money(coupon.discount)}`} color="#15803D" /> : null}
          <Sum label="Subtotal" value={money(subtotal - (coupon?.discount || 0))} bold />
          <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>Shipping is added at checkout</Text>
          <Btn label="Checkout" onPress={() => (auth ? nav.go('checkout', { coupon: coupon?.code }) : nav.go('auth', { mode: 'login', then: 'cart' }))} />
        </View>
      )}
    </SafeAreaView>
  );
}

export function Checkout({ nav, auth, params, cart, cartApi }) {
  const [f, setF] = useState({ name: auth.user.name, phone: '', address: '', city: '', state: '', zip: '', country: 'US' });
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState([]);
  const [picked, setPicked] = useState(null); // id of the saved address in use
  const [keep, setKeep] = useState(false);
  const set = (k) => (v) => { setF({ ...f, [k]: v }); setPicked(null); };
  const use = (a) => { setPicked(a.id); setF({ name: a.name, phone: a.phone || '', address: [a.address, a.address2].filter(Boolean).join(', '), city: a.city, state: a.state, zip: a.zip, country: 'US' }); };

  useEffect(() => {
    call('/addresses', {}, auth.token).then((list) => { setSaved(list); const d = list.find((a) => a.is_default) || list[0]; if (d) use(d); else setKeep(true); }).catch(() => {});
  }, []);

  const place = async () => {
    if (busy) return;
    setBusy(true); setErr('');
    try {
      const body = { ...f, coupon: params.coupon, items: cart.map((i) => ({ slug: i.slug, qty: i.qty, color: i.color, size: i.size, offer_id: i.offer_id })) };
      const r = await call('/orders', { method: 'POST', body }, auth.token);
      // Remember a new US address for next time; the order is already placed, so a failure here is not shown.
      if (keep && !picked && f.country === 'US') call('/addresses', { method: 'POST', body: { ...f, label: 'Home' } }, auth.token).catch(() => {});
      cartApi.clear();
      // The order exists now; if paying fails or is cancelled, Purchases has a Pay now button for it.
      try { await payOrder(r.order, r.pay_url, auth.token); } catch (e) { alert(e.message); }
      nav.reset('home', 'orders');
    } catch (e) { setErr(e.message); } finally { setBusy(false); }
  };

  const field = (k, ph, extra, st) => <TextInput placeholder={ph} placeholderTextColor="#9CA3AF" value={f[k]} onChangeText={set(k)} style={{ ...inputStyle, ...st }} {...extra} />;
  const subtotal = cart.reduce((t, i) => t + i.price * i.qty, 0);
  return (
    <SafeAreaView style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 16 }} keyboardShouldPersistTaps="handled">
        <Back onPress={nav.back} label="Cart" />
        <Title>Checkout</Title>
        {params.coupon ? <Text style={{ color: '#15803D', fontWeight: '600', marginBottom: 6 }}>Coupon {params.coupon} will be applied.</Text> : null}
        <View style={{ ...card, padding: 16 }}>
          <Text style={{ fontWeight: '800', color: INK, fontSize: 16 }}>Delivery address</Text>
          {saved.length ? (
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 10 }} contentContainerStyle={{ gap: 8 }}>
              {saved.map((a) => (
                <Pressable key={a.id} onPress={() => use(a)} style={{ paddingHorizontal: 16, paddingVertical: 9, borderRadius: 20, backgroundColor: picked === a.id ? GOLD : '#fff', borderWidth: 1, borderColor: picked === a.id ? GOLD : '#E5E7EB' }}>
                  <Text style={{ color: picked === a.id ? '#fff' : INK }}>{a.label}</Text>
                </Pressable>
              ))}
            </ScrollView>
          ) : null}
          {field('name', 'Full name')}
          {field('phone', 'Phone', { keyboardType: 'phone-pad' })}
          {field('address', 'Street address')}
          {field('city', 'City')}
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <View style={{ flex: 1 }}><StatePicker value={f.state} onChange={set('state')} /></View>
            {field('zip', 'ZIP', { keyboardType: 'number-pad' }, { flex: 1 })}
            {field('country', 'Country', { autoCapitalize: 'characters', maxLength: 2 }, { width: 80 })}
          </View>
          {!picked ? (
            <Pressable onPress={() => setKeep(!keep)} style={{ flexDirection: 'row', alignItems: 'center', marginTop: 14, gap: 8 }}>
              <Ionicons name={keep ? 'checkbox' : 'square-outline'} size={22} color={GOLD} />
              <Text style={{ color: INK }}>Save this address for next time</Text>
            </Pressable>
          ) : null}
        </View>
        <View style={{ ...card, padding: 16, marginTop: 14 }}>
          <Text style={{ fontWeight: '800', color: INK, fontSize: 16, marginBottom: 6 }}>Order summary</Text>
          {cart.map((i) => <Sum key={i.key} label={`${i.qty} x ${i.name}`.slice(0, 38)} value={money(i.price * i.qty)} />)}
          <View style={{ height: 1, backgroundColor: '#E5E7EB', marginVertical: 10 }} />
          <Sum label="Subtotal" value={money(subtotal)} bold />
          <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>Shipping and any coupon are added when you place the order.</Text>
        </View>
        <Err>{err}</Err>
      </ScrollView>
      <View style={{ padding: 12, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB' }}>
        <Btn label={busy ? 'Placing order...' : 'Place order & pay by card'} disabled={busy} onPress={place} />
      </View>
    </SafeAreaView>
  );
}

export function Wishlist({ nav, auth }) {
  const [list, setList] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => { if (auth) call('/wishlist', {}, auth.token).then(setList).catch((e) => setErr(e.message)); }, [auth?.token]);
  if (!auth) return <GuestPrompt nav={nav} title="Saved items" />;
  return (
    <Screen>
      <Title>Saved items</Title>
      {err ? <Err>{err}</Err> : !list ? <ActivityIndicator color={GOLD} /> : (
        <FlatList data={list} keyExtractor={(p) => String(p.id)} ListEmptyComponent={<Empty icon="heart-outline" text="Nothing saved yet. Tap the heart on a product." label="Browse products" onPress={() => nav.reset('home')} />}
          renderItem={({ item }) => (
            <Pressable onPress={() => nav.go('detail', { slug: item.slug })} style={{ ...card, flexDirection: 'row', padding: 12, marginBottom: 10, alignItems: 'center' }}>
              <Thumb uri={item.image} />
              <View style={{ flex: 1, marginLeft: 12 }}>
                <Text numberOfLines={2} style={{ color: INK, fontWeight: '600' }}>{item.name}</Text>
                <Price p={item} style={{ color: GOLD, fontWeight: '800', fontSize: 16, marginTop: 4 }} />
              </View>
              <Ionicons name="chevron-forward" size={20} color={MUTED} />
            </Pressable>
          )} />
      )}
    </Screen>
  );
}

export function GuestPrompt({ nav, title }) {
  return (
    <Screen>
      <Title>{title}</Title>
      <View style={{ ...card, padding: 20, alignItems: 'center', marginTop: 8 }}>
        <View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="person-outline" size={34} color={GOLD} /></View>
        <Text style={{ color: INK, marginTop: 12, fontSize: 15 }}>Sign in to see this.</Text>
        <View style={{ alignSelf: 'stretch' }}>
          <Btn label="Sign in" onPress={() => nav.go('auth', { mode: 'login' })} />
          <Btn label="Create account" solid={false} onPress={() => nav.go('auth', { mode: 'register', type: 'buyer' })} />
        </View>
      </View>
    </Screen>
  );
}

export function Orders({ nav, auth }) {
  const { items, err, more, refreshing, refresh } = usePaged('/orders', auth?.token);
  if (!auth) return <GuestPrompt nav={nav} title="Purchases" />;
  return (
    <Screen>
      <Back onPress={nav.back} />
      <Title>My purchases</Title>
      {err ? <Err>{err}</Err> : !items ? <ActivityIndicator color={GOLD} /> : (
        <FlatList data={items} keyExtractor={(o) => o.order} onEndReached={more} refreshing={refreshing} onRefresh={refresh}
          ListEmptyComponent={<Empty icon="receipt-outline" text="No orders yet." label="Start shopping" onPress={() => nav.reset('home')} />}
          renderItem={({ item }) => (
            <Pressable onPress={() => nav.go('order', { tracking: item.order })} style={{ ...card, padding: 14, marginBottom: 10, flexDirection: 'row', alignItems: 'center' }}>
              <View style={{ flex: 1 }}>
                <Text style={{ color: INK, fontWeight: '800' }}>{item.order}</Text>
                <Text style={{ color: MUTED, marginVertical: 4 }}>{item.date}</Text>
                <Pill text={item.paid ? item.status : 'awaiting payment'} />
              </View>
              <Text style={{ color: GOLD, fontWeight: '800', fontSize: 17, marginRight: 8 }}>{money(item.total)}</Text>
              <Ionicons name="chevron-forward" size={20} color={MUTED} />
            </Pressable>
          )} />
      )}
    </Screen>
  );
}

export function OrderDetail({ nav, auth, params }) {
  const [o, setO] = useState(null);
  const [err, setErr] = useState('');
  const load = () => call(`/orders/${params.tracking}`, {}, auth.token).then(setO).catch((e) => setErr(e.message));
  useEffect(() => { load(); }, [params.tracking]);
  const steps = ['pending', 'processing', 'shipped', 'delivered'];
  const at = o ? steps.indexOf(o.status) : -1;
  return (
    <SafeAreaView style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Back onPress={nav.back} label="Orders" />
        {err ? <Err>{err}</Err> : !o ? <ActivityIndicator color={GOLD} style={{ marginTop: 20 }} /> : (
          <>
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 12 }}>
              <View><Text style={{ fontSize: 22, fontWeight: '800', color: INK }}>{o.order}</Text><Text style={{ color: MUTED, marginTop: 2 }}>Placed {o.date}</Text></View>
              <Pill text={o.status} />
            </View>
            {o.status !== 'cancelled' ? (
              <View style={{ ...card, flexDirection: 'row', padding: 16, marginTop: 14 }}>
                {steps.map((st, i) => (
                  <View key={st} style={{ flex: 1, alignItems: 'center' }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', alignSelf: 'stretch' }}>
                      <View style={{ flex: 1, height: 3, backgroundColor: i === 0 ? 'transparent' : i <= at ? GOLD : '#E5E7EB' }} />
                      <View style={{ width: 26, height: 26, borderRadius: 13, backgroundColor: i <= at ? GOLD : '#E5E7EB', alignItems: 'center', justifyContent: 'center' }}>
                        {i <= at ? <Ionicons name="checkmark" size={16} color="#fff" /> : null}
                      </View>
                      <View style={{ flex: 1, height: 3, backgroundColor: i === steps.length - 1 ? 'transparent' : i < at ? GOLD : '#E5E7EB' }} />
                    </View>
                    <Text style={{ fontSize: 11, marginTop: 6, color: i <= at ? INK : '#9CA3AF', textTransform: 'capitalize' }}>{st}</Text>
                  </View>
                ))}
              </View>
            ) : null}
            {o.parcels.map((c, n) => (
              <View key={n} style={{ ...card, padding: 14, marginTop: 12 }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><Ionicons name="cube-outline" size={20} color={GOLD} /><Text style={{ color: INK, fontWeight: '700' }}>Parcel {n + 1}</Text><Pill text={c.status} /></View>
                {c.carrier ? <Text style={{ color: MUTED, marginTop: 6 }}>{c.carrier} {c.tracking}{c.shipped_at ? ` · shipped ${c.shipped_at}` : ''}</Text> : null}
                {c.url ? <Pressable onPress={() => Linking.openURL(c.url)}><Text style={{ color: GOLD, fontWeight: '700', marginTop: 6 }}>Track with carrier</Text></Pressable> : null}
              </View>
            ))}
            <View style={{ ...card, padding: 14, marginTop: 12, flexDirection: 'row', gap: 10 }}>
              <Ionicons name="location-outline" size={20} color={GOLD} />
              <View style={{ flex: 1 }}><Text style={{ color: INK, fontWeight: '700' }}>Ship to</Text><Text style={{ color: MUTED, marginTop: 2 }}>{o.ship_to}</Text></View>
            </View>
            <View style={{ ...card, padding: 14, marginTop: 12 }}>
              <Text style={{ color: INK, fontWeight: '800', marginBottom: 4 }}>Items</Text>
              {o.items.map((i, n) => <Sum key={n} label={`${i.qty} x ${i.name}`.slice(0, 40)} value={money(i.price * i.qty)} />)}
              <View style={{ height: 1, backgroundColor: '#E5E7EB', marginVertical: 10 }} />
              {o.coupon > 0 ? <Sum label="Coupon" value={`-${money(o.coupon)}`} color="#15803D" /> : null}
              <Sum label="Shipping" value={money(o.shipping)} />
              <Sum label="Total" value={money(o.total)} bold />
            </View>
            {o.pay_url ? <Btn label="Pay now" onPress={async () => { try { await payOrder(o.order, o.pay_url, auth.token); } catch (e) { alert(e.message); } load(); }} /> : null}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}
