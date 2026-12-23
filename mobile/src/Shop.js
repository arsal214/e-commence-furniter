import { useEffect, useState } from 'react';
import { ActivityIndicator, Dimensions, FlatList, Image, Linking, Pressable, SafeAreaView, ScrollView, Text, TextInput, View } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import { Back, BG, Btn, Err, GOLD, INK, MUTED, Stars, Title, call, inputStyle, money, payOrder, usePaged } from './common';

const W = Dimensions.get('window').width;
const Screen = ({ children, pad = 16 }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: pad }}>{children}</SafeAreaView>;
const priceText = (p) => `${p.from ? 'From ' : ''}${money(p.price)}`;
const Price = ({ p, style }) => (
  <Text style={style}>{priceText(p)}{p.was_price && !p.from ? <Text style={{ color: MUTED, fontWeight: '400', textDecorationLine: 'line-through' }}>  {p.was_price}</Text> : null}</Text>
);

export function Home({ nav, auth }) {
  const [cats, setCats] = useState([]);
  const [cat, setCat] = useState(null);
  const [q, setQ] = useState('');
  const [dq, setDq] = useState('');
  useEffect(() => { call('/categories').then(setCats).catch(() => {}); }, []);
  useEffect(() => { const t = setTimeout(() => setDq(q), 300); return () => clearTimeout(t); }, [q]);
  const { items, err, more, refreshing, refresh } = usePaged(`/products?${cat ? `category=${cat}&` : ''}q=${encodeURIComponent(dq)}`);

  const header = (
    <View>
      <Text style={{ fontSize: 24, fontWeight: '800', color: GOLD, marginBottom: 10 }}>PeytonGhalib</Text>
      <TextInput value={q} onChangeText={setQ} placeholder="Search for anything" style={{ ...inputStyle, marginTop: 0 }} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginVertical: 10 }} contentContainerStyle={{ gap: 8 }}>
        {[{ slug: null, name: 'All' }, ...cats].map((c) => (
          <Pressable key={c.slug ?? 'all'} onPress={() => setCat(c.slug)} style={{ paddingHorizontal: 14, paddingVertical: 8, borderRadius: 20, backgroundColor: cat === c.slug ? GOLD : '#fff', borderWidth: 1, borderColor: GOLD }}>
            <Text style={{ color: cat === c.slug ? '#fff' : INK }}>{c.name}</Text>
          </Pressable>
        ))}
      </ScrollView>
      {!auth ? (
        <View style={{ backgroundColor: '#fff', borderRadius: 12, padding: 16, marginBottom: 8, alignItems: 'center' }}>
          <Text style={{ color: INK, textAlign: 'center' }}>Sign in so we can personalize your experience</Text>
          <View style={{ flexDirection: 'row', gap: 24, marginTop: 10 }}>
            <Pressable onPress={() => nav.go('auth', { mode: 'register', type: 'buyer' })}><Text style={{ color: GOLD, fontWeight: '700' }}>Create account</Text></Pressable>
            <Pressable onPress={() => nav.go('auth', { mode: 'login' })}><Text style={{ color: GOLD, fontWeight: '700' }}>Sign in</Text></Pressable>
          </View>
        </View>
      ) : null}
      <Err>{err}</Err>
    </View>
  );

  return (
    <Screen pad={12}>
      <FlatList data={items || []} numColumns={2} keyExtractor={(p) => String(p.id)} ListHeaderComponent={header}
        onEndReached={more} onEndReachedThreshold={0.5} refreshing={refreshing} onRefresh={refresh}
        ListEmptyComponent={items ? <Text style={{ textAlign: 'center', marginTop: 40 }}>No products found</Text> : <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} />}
        renderItem={({ item }) => (
          <Pressable onPress={() => nav.go('detail', { slug: item.slug })} style={{ flex: 1, margin: 6, backgroundColor: '#fff', borderRadius: 12, overflow: 'hidden' }}>
            {item.image ? <Image source={{ uri: item.image }} style={{ height: 140, backgroundColor: '#eee' }} /> : <View style={{ height: 140, backgroundColor: '#eee' }} />}
            <View style={{ padding: 10 }}>
              <Text numberOfLines={2} style={{ color: INK, minHeight: 36 }}>{item.name}</Text>
              <Price p={item} style={{ color: GOLD, fontWeight: '800', marginTop: 4 }} />
            </View>
          </Pressable>
        )} />
    </Screen>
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
    setP(r);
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
      <ScrollView>
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', padding: 16 }}>
          <Back onPress={nav.back} />
          <Pressable onPress={heart}><Text style={{ color: GOLD, fontWeight: '700' }}>{p.wishlisted ? '♥ Saved' : '♡ Save'}</Text></Pressable>
        </View>
        <ScrollView horizontal pagingEnabled>
          {pics.map((u) => <Image key={u} source={{ uri: u }} style={{ width: W, height: 300, backgroundColor: '#eee' }} resizeMode="cover" />)}
        </ScrollView>
        <View style={{ padding: 16 }}>
          <Text style={{ fontSize: 20, fontWeight: '800', color: INK }}>{p.name}</Text>
          {p.review_count ? <Text style={{ color: INK, marginTop: 4 }}><Stars n={p.rating} /> {p.rating} ({p.review_count})</Text> : null}
          <Price p={live ? { ...p, price, from: false, was_price: null } : { ...p, was_price: p.colors.length || p.sizes.length ? null : p.was_price }} style={{ fontSize: 22, color: GOLD, fontWeight: '800', marginVertical: 6 }} />
          {p.seller ? <Text style={{ color: MUTED }}>Sold by {p.seller.name}</Text> : null}
          <Text style={{ color: INK, lineHeight: 20, marginTop: 8 }}>{p.description}</Text>
          {p.colors.length ? <Chips label="Colour" options={p.colors} value={color} onPick={setColor} /> : null}
          {p.sizes.length ? <Chips label="Size" options={p.sizes} value={size} onPick={setSize} /> : null}
          {live ? <Text style={{ color: soldOut ? 'crimson' : 'green', marginTop: 8 }}>{soldOut ? 'Out of stock' : live.stock <= 5 ? `Only ${live.stock} left` : 'In stock'}</Text> : null}
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 16, marginTop: 16 }}>
            <Pressable onPress={() => setQty(Math.max(1, qty - 1))}><Text style={{ fontSize: 28, color: GOLD }}>-</Text></Pressable>
            <Text style={{ fontSize: 18 }}>{qty}</Text>
            <Pressable onPress={() => setQty(Math.min(99, qty + 1))}><Text style={{ fontSize: 28, color: GOLD }}>+</Text></Pressable>
          </View>
          <Btn label={needs ? 'Choose options first' : soldOut ? 'Out of stock' : 'Add to cart'} disabled={needs || soldOut}
            onPress={() => { cartApi.add(p, qty, color, size, price); nav.go('cart'); }} />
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
      </ScrollView>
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
    <Screen>
      <Title>Your cart</Title>
      <FlatList data={cart} keyExtractor={(i) => i.key} ListEmptyComponent={<Text>Your cart is empty.</Text>}
        renderItem={({ item }) => (
          <View style={{ flexDirection: 'row', backgroundColor: '#fff', borderRadius: 10, padding: 10, marginBottom: 8, alignItems: 'center' }}>
            {item.image ? <Image source={{ uri: item.image }} style={{ width: 60, height: 60, borderRadius: 8 }} /> : null}
            <View style={{ flex: 1, marginLeft: 10 }}>
              <Text numberOfLines={2} style={{ color: INK }}>{item.name}</Text>
              {item.color || item.size ? <Text style={{ color: MUTED, fontSize: 12 }}>{[item.color, item.size].filter(Boolean).join(' / ')}</Text> : null}
              <Text style={{ color: GOLD, fontWeight: '700' }}>{money(item.price * item.qty)}</Text>
            </View>
            <Pressable onPress={() => cartApi.setQty(item.key, item.qty - 1)}><Text style={{ fontSize: 26, color: GOLD, paddingHorizontal: 8 }}>-</Text></Pressable>
            <Text>{item.qty}</Text>
            <Pressable onPress={() => cartApi.setQty(item.key, item.qty + 1)}><Text style={{ fontSize: 26, color: GOLD, paddingHorizontal: 8 }}>+</Text></Pressable>
          </View>
        )} />
      {cart.length > 0 && (
        <>
          {auth ? (
            <View style={{ flexDirection: 'row', gap: 8 }}>
              <TextInput value={code} onChangeText={setCode} autoCapitalize="characters" placeholder="Coupon code" style={{ ...inputStyle, flex: 1, marginTop: 0 }} />
              <Pressable onPress={apply} style={{ justifyContent: 'center', paddingHorizontal: 14 }}><Text style={{ color: GOLD, fontWeight: '700' }}>Apply</Text></Pressable>
            </View>
          ) : null}
          <Err>{err}</Err>
          {coupon ? <Text style={{ color: 'green', marginTop: 4 }}>Coupon {coupon.code}: -{money(coupon.discount)}</Text> : null}
          <Text style={{ fontSize: 16, color: INK, marginTop: 6 }}>Subtotal: <Text style={{ fontWeight: '800' }}>{money(subtotal - (coupon?.discount || 0))}</Text> (shipping added at checkout)</Text>
          <Btn label="Checkout" onPress={() => (auth ? nav.go('checkout', { coupon: coupon?.code }) : nav.go('auth', { mode: 'login', then: 'cart' }))} />
        </>
      )}
    </Screen>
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

  const field = (k, ph, extra) => <TextInput placeholder={ph} value={f[k]} onChangeText={set(k)} style={inputStyle} {...extra} />;
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Back onPress={nav.back} label="Cart" />
        <Title>Delivery address</Title>
        {params.coupon ? <Text style={{ color: 'green' }}>Coupon {params.coupon} will be applied.</Text> : null}
        {saved.length ? (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 4 }} contentContainerStyle={{ gap: 8 }}>
            {saved.map((a) => (
              <Pressable key={a.id} onPress={() => use(a)} style={{ paddingHorizontal: 14, paddingVertical: 8, borderRadius: 20, backgroundColor: picked === a.id ? GOLD : '#fff', borderWidth: 1, borderColor: GOLD }}>
                <Text style={{ color: picked === a.id ? '#fff' : INK }}>{a.label}</Text>
              </Pressable>
            ))}
          </ScrollView>
        ) : null}
        {field('name', 'Full name')}
        {field('phone', 'Phone', { keyboardType: 'phone-pad' })}
        {field('address', 'Street address')}
        {field('city', 'City')}
        {field('state', 'State (e.g. TX)', { autoCapitalize: 'characters' })}
        {field('zip', 'ZIP')}
        {field('country', 'Country code (US)', { autoCapitalize: 'characters', maxLength: 2 })}
        {!picked ? <Pressable onPress={() => setKeep(!keep)}><Text style={{ color: INK, marginTop: 10 }}>{keep ? '☑' : '☐'} Save this address for next time</Text></Pressable> : null}
        <Err>{err}</Err>
        <Btn label={busy ? 'Placing order...' : 'Place order & pay by card'} onPress={place} />
      </ScrollView>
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
        <FlatList data={list} keyExtractor={(p) => String(p.id)} ListEmptyComponent={<Text>Nothing saved yet. Tap Save on a product.</Text>}
          renderItem={({ item }) => (
            <Pressable onPress={() => nav.go('detail', { slug: item.slug })} style={{ flexDirection: 'row', backgroundColor: '#fff', borderRadius: 10, padding: 10, marginBottom: 8, alignItems: 'center' }}>
              {item.image ? <Image source={{ uri: item.image }} style={{ width: 60, height: 60, borderRadius: 8 }} /> : null}
              <View style={{ flex: 1, marginLeft: 10 }}>
                <Text numberOfLines={2} style={{ color: INK }}>{item.name}</Text>
                <Price p={item} style={{ color: GOLD, fontWeight: '700' }} />
              </View>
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
      <Text style={{ color: INK }}>Sign in to see this.</Text>
      <Btn label="Sign in" onPress={() => nav.go('auth', { mode: 'login' })} />
      <Btn label="Create account" solid={false} onPress={() => nav.go('auth', { mode: 'register', type: 'buyer' })} />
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
        <FlatList data={items} keyExtractor={(o) => o.order} onEndReached={more} refreshing={refreshing} onRefresh={refresh} ListEmptyComponent={<Text>No orders yet.</Text>}
          renderItem={({ item }) => (
            <Pressable onPress={() => nav.go('order', { tracking: item.order })} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 14, marginBottom: 8 }}>
              <Text style={{ color: INK, fontWeight: '700' }}>{item.order}</Text>
              <Text style={{ color: MUTED }}>{item.date} - {item.paid ? item.status : 'awaiting payment'}</Text>
              <Text style={{ color: GOLD, fontWeight: '800' }}>{money(item.total)}</Text>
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
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Back onPress={nav.back} label="Orders" />
        {err ? <Err>{err}</Err> : !o ? <ActivityIndicator color={GOLD} style={{ marginTop: 20 }} /> : (
          <>
            <Text style={{ fontSize: 22, fontWeight: '800', color: INK, marginTop: 12 }}>{o.order}</Text>
            <Text style={{ color: MUTED }}>Placed {o.date}</Text>
            {o.status === 'cancelled' ? <Text style={{ color: 'crimson', marginTop: 12 }}>Cancelled</Text> : (
              <View style={{ flexDirection: 'row', marginTop: 16 }}>
                {steps.map((s, i) => (
                  <View key={s} style={{ flex: 1, alignItems: 'center' }}>
                    <View style={{ height: 8, alignSelf: 'stretch', backgroundColor: i <= at ? GOLD : '#e8dccb' }} />
                    <Text style={{ fontSize: 11, marginTop: 4, color: i <= at ? INK : '#aaa' }}>{s}</Text>
                  </View>
                ))}
              </View>
            )}
            {o.parcels.map((c, n) => (
              <View key={n} style={{ marginTop: 12 }}>
                <Text style={{ color: INK }}>Parcel {n + 1}: {c.status}{c.carrier ? ` - ${c.carrier} ${c.tracking}` : ''}{c.shipped_at ? ` (shipped ${c.shipped_at})` : ''}</Text>
                {c.url ? <Pressable onPress={() => Linking.openURL(c.url)}><Text style={{ color: GOLD, fontWeight: '700' }}>Track with carrier</Text></Pressable> : null}
              </View>
            ))}
            <Text style={{ marginTop: 12, color: INK }}>Ship to: {o.ship_to}</Text>
            <View style={{ backgroundColor: '#fff', borderRadius: 10, padding: 12, marginTop: 12 }}>
              {o.items.map((i, n) => <Text key={n} style={{ color: INK, marginBottom: 4 }}>{i.qty} x {i.name} - {money(i.price * i.qty)}</Text>)}
              {o.coupon > 0 ? <Text style={{ color: 'green', marginTop: 6 }}>Coupon -{money(o.coupon)}</Text> : null}
              <Text style={{ color: MUTED, marginTop: 6 }}>Shipping {money(o.shipping)}</Text>
              <Text style={{ color: GOLD, fontWeight: '800' }}>Total {money(o.total)}</Text>
            </View>
            {o.pay_url ? <Btn label="Pay now" onPress={async () => { try { await payOrder(o.order, o.pay_url, auth.token); } catch (e) { alert(e.message); } load(); }} /> : null}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}
