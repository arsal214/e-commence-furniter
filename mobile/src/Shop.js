import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Image, Linking, Pressable, ScrollView, Text, TextInput, View, useWindowDimensions } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import { Ionicons } from '@expo/vector-icons';
import { interestQuery, loadInterest, noteCategory, noteSearch, noteView } from './interest';
import { SafeAreaView, Back, BG, Btn, Err, GOLD, INK, MAXW, MUTED, NAVY, card, Stars, Title, call, inputStyle, money, payOrder, usePaged } from './common';

const Screen = ({ children, pad = 16 }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: pad }}>{children}</SafeAreaView>;
const priceText = (p) => `${p.from ? 'From ' : ''}${money(p.price)}`;
const Price = ({ p, style }) => (
  <Text style={style}>{priceText(p)}{p.was_price && !p.from ? <Text style={{ color: MUTED, fontWeight: '400', textDecorationLine: 'line-through' }}>  {p.was_price}</Text> : null}</Text>
);

const Empty = ({ icon, text, label, onPress }) => (
  <View style={{ alignItems: 'center', paddingVertical: 48, paddingHorizontal: 24 }}>
    <View style={{ width: 84, height: 84, borderRadius: 42, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={38} color={GOLD} /></View>
    <Text style={{ color: MUTED, fontSize: 15, marginTop: 14, textAlign: 'center' }}>{text}</Text>
    {label ? <View style={{ alignSelf: 'stretch', marginTop: 8 }}><Btn label={label} onPress={onPress} /></View> : null}
  </View>
);
const TONES = { delivered: ['#DCFCE7', '#15803D'], shipped: ['#DBEAFE', '#1D4ED8'], processing: ['#FFEDD5', '#C2410C'], pending: ['#F3F4F6', '#4B5563'], cancelled: ['#FEE2E2', '#B91C1C'] };
const Pill = ({ text }) => {
  const [bg, fg] = TONES[text] || TONES.pending;
  return <View style={{ backgroundColor: bg, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' }}><Text style={{ color: fg, fontWeight: '700', fontSize: 12, textTransform: 'capitalize' }}>{text}</Text></View>;
};
const Thumb = ({ uri, size = 72 }) => (uri ? <Image source={{ uri }} style={{ width: size, height: size, borderRadius: 10, backgroundColor: '#F3F4F6' }} /> : <View style={{ width: size, height: size, borderRadius: 10, backgroundColor: '#F3F4F6' }} />);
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

export function Home({ nav, auth, cart = [] }) {
  const [cats, setCats] = useState([]);
  const [banners, setBanners] = useState([]);
  const [cat, setCat] = useState(null);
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
  const pick = (slug) => { setCat(slug); if (slug) noteCategory(slug); };
  const { items, err, more } = usePaged(ready ? `/products?${cat ? `category=${cat}&` : ''}q=${encodeURIComponent(dq)}&seed=${seed}&${interestQuery()}` : '');
  const openBanner = (b) => {
    if (b.target_type === 'product' && b.target) nav.go('detail', { slug: b.target });
    else if (b.target_type === 'category' && b.target) pick(b.target);
  };
  const catName = cat ? cats.find((c) => c.slug === cat)?.name : null;

  const header = (
    <View>
      <Banners banners={banners} width={winW - 24} onOpen={openBanner} />
      <SectionHead title="Popular categories" onAll={cat ? () => setCat(null) : null} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 14, paddingVertical: 4, paddingHorizontal: 2 }}>
        {[{ slug: null, name: 'All' }, ...cats].map((c, n) => {
          const on = cat === c.slug;
          return (
            <Pressable key={c.slug ?? 'all'} onPress={() => pick(c.slug)} style={{ width: 88, alignItems: 'center' }}>
              <View style={{ width: 80, height: 80, borderRadius: 22, padding: 3, borderWidth: 2.5, borderColor: on ? GOLD : 'transparent', backgroundColor: '#fff', elevation: on ? 4 : 2, shadowColor: '#111827', shadowOpacity: 0.08, shadowRadius: 6, shadowOffset: { width: 0, height: 2 } }}>
                <View style={{ flex: 1, borderRadius: 17, overflow: 'hidden', backgroundColor: on ? GOLD : TINTS[n % TINTS.length], alignItems: 'center', justifyContent: 'center' }}>
                  {c.image ? <Image source={{ uri: c.image }} style={{ width: '100%', height: '100%' }} resizeMode="cover" /> : <Ionicons name={`${c.slug ? catIcon(c.slug) : 'apps'}-outline`} size={30} color={on ? '#fff' : GOLD} />}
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
      <SectionHead title={dq ? `Results for "${dq}"` : catName || 'Latest products'} />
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
        renderItem={({ item }) => (
          <Pressable onPress={() => nav.go('detail', { slug: item.slug })} style={{ ...card, flex: 1 / cols, margin: 6, overflow: 'hidden' }}>
            {item.image ? <Image source={{ uri: item.image }} style={{ aspectRatio: 1, backgroundColor: '#F3F4F6' }} resizeMode="cover" /> : <View style={{ aspectRatio: 1, backgroundColor: '#F3F4F6' }} />}
            <View style={{ padding: 10 }}>
              {item.category ? <Text numberOfLines={1} style={{ color: GOLD, fontSize: 11, fontWeight: '700' }}>{item.category}</Text> : null}
              <Text numberOfLines={2} style={{ color: INK, minHeight: 36, fontSize: 13, lineHeight: 18, marginTop: 2 }}>{item.name}</Text>
              <Price p={item} style={{ color: INK, fontWeight: '800', fontSize: 16, marginTop: 4 }} />
            </View>
          </Pressable>
        )} />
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

export function Detail({ nav, auth, params, cartApi }) {
  const { slug } = params;
  const W = Math.min(useWindowDimensions().width, 720);
  const [pic, setPic] = useState(0);
  const [p, setP] = useState(null);
  const [qty, setQty] = useState(1);
  const [color, setColor] = useState(null);
  const [size, setSize] = useState(null);
  const [live, setLive] = useState(null); // { price, stock } for the chosen options
  const [err, setErr] = useState('');
  const [rate, setRate] = useState({ rating: 0, comment: '' });
  const [photos, setPhotos] = useState([]);
  const [msg, setMsg] = useState('');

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

  const heart = async () => {
    if (!auth) return nav.go('auth', { mode: 'login' });
    const r = await call(`/wishlist/${slug}`, { method: 'POST' }, auth.token).catch((e) => setErr(e.message));
    if (r) setP({ ...p, wishlisted: r.wishlisted });
  };

  const pickPhotos = async () => {
    const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: 3, quality: 0.8 });
    if (!r.canceled) setPhotos(r.assets.slice(0, 3));
  };
  const submitReview = async () => {
    if (!auth) return nav.go('auth', { mode: 'login' });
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
  const messageSeller = () => (auth ? nav.go('thread', { seller: p.seller.slug, name: p.seller.name }) : nav.go('auth', { mode: 'login' }));

  if (!p) return <Screen>{err ? <Err>{err}</Err> : <ActivityIndicator color={GOLD} />}<Back onPress={nav.back} /></Screen>;
  const pics = p.images?.length ? p.images : p.image ? [p.image] : [];
  const price = live ? live.price : p.price;
  const soldOut = live && live.stock < 1;
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ alignItems: 'center' }}>
        <View style={{ width: W }}>
          <View>
            <ScrollView horizontal pagingEnabled showsHorizontalScrollIndicator={false} onMomentumScrollEnd={(e) => setPic(Math.round(e.nativeEvent.contentOffset.x / W))}>
              {pics.map((u) => <Image key={u} source={{ uri: u }} style={{ width: W, height: W * 0.9, backgroundColor: '#F3F4F6' }} resizeMode="cover" />)}
            </ScrollView>
            <Pressable onPress={nav.back} accessibilityLabel="Back" style={{ position: 'absolute', top: 12, left: 12, width: 42, height: 42, borderRadius: 21, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center', elevation: 3 }}>
              <Ionicons name="chevron-back" size={24} color={INK} />
            </Pressable>
            <Pressable onPress={heart} accessibilityLabel="Save" style={{ position: 'absolute', top: 12, right: 12, width: 42, height: 42, borderRadius: 21, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center', elevation: 3 }}>
              <Ionicons name={p.wishlisted ? 'heart' : 'heart-outline'} size={22} color={GOLD} />
            </Pressable>
            {pics.length > 1 ? (
              <View style={{ position: 'absolute', bottom: 34, alignSelf: 'center', flexDirection: 'row', gap: 6 }}>
                {pics.map((u, i) => <View key={u} style={{ width: i === pic ? 18 : 7, height: 7, borderRadius: 4, backgroundColor: i === pic ? GOLD : 'rgba(255,255,255,0.8)' }} />)}
              </View>
            ) : null}
          </View>
        <View style={{ padding: 16, marginTop: -22, backgroundColor: BG, borderTopLeftRadius: 24, borderTopRightRadius: 24 }}>
          <Text style={{ fontSize: 20, fontWeight: '800', color: INK, lineHeight: 26 }}>{p.name}</Text>
          {p.review_count ? <Text style={{ color: INK, marginTop: 4 }}><Stars n={p.rating} /> {p.rating} ({p.review_count})</Text> : null}
          <Price p={live ? { ...p, price, from: false, was_price: null } : { ...p, was_price: p.colors.length || p.sizes.length ? null : p.was_price }} style={{ fontSize: 26, color: GOLD, fontWeight: '800', marginVertical: 8 }} />
          {p.seller ? <Text style={{ color: MUTED }}>Sold by <Text style={{ color: INK, fontWeight: '700' }}>{p.seller.name}</Text></Text> : null}
          <Text style={{ color: INK, lineHeight: 21, marginTop: 10 }}>{p.description}</Text>
          {p.colors.length ? <Chips label="Colour" options={p.colors} value={color} onPick={setColor} /> : null}
          {p.sizes.length ? <Chips label="Size" options={p.sizes} value={size} onPick={setSize} /> : null}
          {live ? <Text style={{ color: soldOut ? 'crimson' : '#15803D', fontWeight: '700', marginTop: 10 }}>{soldOut ? 'Out of stock' : live.stock <= 5 ? `Only ${live.stock} left` : 'In stock'}</Text> : null}
          {p.seller ? <Btn label="Message seller" solid={false} onPress={messageSeller} /> : null}

          <Text style={{ fontSize: 18, fontWeight: '800', color: INK, marginTop: 24 }}>Reviews</Text>
          {p.reviews.length ? p.reviews.map((r, i) => (
            <View key={i} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 10, marginTop: 8 }}>
              <Text style={{ color: INK, fontWeight: '700' }}>{r.name} {r.verified ? '· Verified purchase' : ''}</Text>
              <Stars n={r.rating} />
              {r.comment ? <Text style={{ color: INK }}>{r.comment}</Text> : null}
              {r.photos.length ? <ScrollView horizontal style={{ marginTop: 6 }} contentContainerStyle={{ gap: 6 }}>{r.photos.map((u) => <Image key={u} source={{ uri: u }} style={{ width: 70, height: 70, borderRadius: 6 }} />)}</ScrollView> : null}
              {r.reply ? <Text style={{ color: MUTED, marginTop: 4 }}>Seller: {r.reply}</Text> : null}
              <Text style={{ color: '#aaa', fontSize: 11 }}>{r.date}</Text>
            </View>
          )) : <Text style={{ color: MUTED, marginTop: 6 }}>No reviews yet.</Text>}

          <Text style={{ fontSize: 16, fontWeight: '700', color: INK, marginTop: 20 }}>{p.my_review ? 'Edit your review' : 'Write a review'}</Text>
          <View style={{ flexDirection: 'row', gap: 6, marginTop: 6 }}>
            {[1, 2, 3, 4, 5].map((n) => <Pressable key={n} onPress={() => setRate({ ...rate, rating: n })}><Text style={{ fontSize: 30, color: GOLD }}>{n <= rate.rating ? '★' : '☆'}</Text></Pressable>)}
          </View>
          <TextInput value={rate.comment} onChangeText={(t) => setRate({ ...rate, comment: t })} placeholder="Share your experience (optional)" multiline maxLength={1000} style={{ ...inputStyle, minHeight: 70 }} />
          <Pressable onPress={pickPhotos}><Text style={{ color: GOLD, marginTop: 10, fontWeight: '700' }}>{photos.length ? `${photos.length} photo(s) chosen - change` : '+ Add photos (up to 3)'}</Text></Pressable>
          {photos.length ? <ScrollView horizontal style={{ marginTop: 6 }} contentContainerStyle={{ gap: 6 }}>{photos.map((a) => <Image key={a.uri} source={{ uri: a.uri }} style={{ width: 70, height: 70, borderRadius: 6 }} />)}</ScrollView> : null}
          {msg ? <Text style={{ color: INK, marginTop: 6 }}>{msg}</Text> : null}
          <Btn label={auth ? 'Submit review' : 'Sign in to review'} solid={false} onPress={submitReview} />
        </View>
        </View>
      </ScrollView>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: '#E5E7EB' }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: '#E5E7EB', borderRadius: 12 }}>
          <Pressable onPress={() => setQty(Math.max(1, qty - 1))} hitSlop={6} style={{ width: 40, height: 48, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="remove" size={20} color={GOLD} /></Pressable>
          <Text style={{ fontSize: 16, fontWeight: '700', minWidth: 22, textAlign: 'center', color: INK }}>{qty}</Text>
          <Pressable onPress={() => setQty(Math.min(99, qty + 1))} hitSlop={6} style={{ width: 40, height: 48, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="add" size={20} color={GOLD} /></Pressable>
        </View>
        <View style={{ flex: 1 }}>
          <Btn label={needs ? 'Choose options first' : soldOut ? 'Out of stock' : 'Add to cart'} disabled={needs || soldOut}
            onPress={() => { cartApi.add(p, qty, color, size, price); nav.go('cart'); }} />
        </View>
      </View>
    </SafeAreaView>
  );
}

export function Cart({ nav, auth, cart, cartApi }) {
  const [code, setCode] = useState('');
  const [coupon, setCoupon] = useState(null); // { code, discount }
  const [err, setErr] = useState('');
  const subtotal = cart.reduce((t, i) => t + i.price * i.qty, 0);
  const lines = cart.map((i) => ({ slug: i.slug, qty: i.qty, color: i.color, size: i.size }));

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
        ListEmptyComponent={<Empty icon="cart-outline" text="Your cart is empty." label="Start shopping" onPress={() => nav.reset('home')} />}
        renderItem={({ item }) => (
          <View style={{ ...card, flexDirection: 'row', padding: 12, marginBottom: 10 }}>
            <Thumb uri={item.image} />
            <View style={{ flex: 1, marginLeft: 12 }}>
              <Text numberOfLines={2} style={{ color: INK, fontWeight: '600', lineHeight: 19 }}>{item.name}</Text>
              {item.color || item.size ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>{[item.color, item.size].filter(Boolean).join(' / ')}</Text> : null}
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 8 }}>
                <Text style={{ color: GOLD, fontWeight: '800', fontSize: 16 }}>{money(item.price * item.qty)}</Text>
                <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: '#F3F4F6', borderRadius: 20 }}>
                  <Pressable onPress={() => cartApi.setQty(item.key, item.qty - 1)} hitSlop={8} style={{ width: 34, height: 34, alignItems: 'center', justifyContent: 'center' }}>
                    <Ionicons name={item.qty > 1 ? 'remove' : 'trash-outline'} size={18} color={item.qty > 1 ? GOLD : '#B91C1C'} />
                  </Pressable>
                  <Text style={{ minWidth: 20, textAlign: 'center', fontWeight: '700', color: INK }}>{item.qty}</Text>
                  <Pressable onPress={() => cartApi.setQty(item.key, item.qty + 1)} hitSlop={8} style={{ width: 34, height: 34, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="add" size={18} color={GOLD} /></Pressable>
                </View>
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
      const body = { ...f, coupon: params.coupon, items: cart.map((i) => ({ slug: i.slug, qty: i.qty, color: i.color, size: i.size })) };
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
            {field('state', 'State', { autoCapitalize: 'characters' }, { flex: 1 })}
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
