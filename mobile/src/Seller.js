import { useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Linking, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { SafeAreaView, Back, BG, Btn, Err, GOLD, INK, MUTED, WEB, call, card, inputStyle, money, usePaged } from './common';
import { Empty, Thumb } from './Shop';

const Screen = ({ children }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: 16 }}>{children}</SafeAreaView>;
const Head = ({ title, sub }) => (
  <View style={{ marginTop: 10, marginBottom: 14 }}>
    <Text style={{ fontSize: 26, fontWeight: '800', color: INK }}>{title}</Text>
    {sub ? <Text style={{ color: MUTED, marginTop: 2 }}>{sub}</Text> : null}
  </View>
);
const Chip = ({ text, bg, fg }) => <View style={{ backgroundColor: bg, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 3 }}><Text style={{ color: fg, fontSize: 11.5, fontWeight: '700' }}>{text}</Text></View>;
const Seg = ({ tabs, value, onPick }) => (
  <View style={{ flexDirection: 'row', backgroundColor: '#E5E7EB', borderRadius: 14, padding: 4, marginBottom: 12 }}>
    {tabs.map(([k, n]) => (
      <Pressable key={k} onPress={() => onPick(k)} style={{ flex: 1, paddingVertical: 10, borderRadius: 11, alignItems: 'center', backgroundColor: value === k ? '#fff' : 'transparent', elevation: value === k ? 2 : 0 }}>
        <Text style={{ color: value === k ? GOLD : MUTED, fontWeight: value === k ? '800' : '600' }}>{n}</Text>
      </Pressable>
    ))}
  </View>
);

// What a seller can do from the app once approved.
const CAN = [
  ['pricetags-outline', 'Manage your listings', 'Update prices and stock in seconds.'],
  ['receipt-outline', 'Ship orders', 'Add tracking and mark orders delivered.'],
  ['wallet-outline', 'Track your payouts', 'See what is coming and what was paid.'],
  ['bar-chart-outline', 'See how you are doing', 'Sales, low-stock alerts and more.'],
  ['chatbubbles-outline', 'Message buyers', 'Answer questions and offers on the go.'],
];

/** The Sell tab: sellers get their tools; everyone else sees what selling offers, with Sign in and (if the admin allows) Open seller sign-up. */
export function Sell({ nav, auth, onLogout, setAsBuyer }) {
  const [cfg, setCfg] = useState(null); // { seller_signup } from Admin > Store Settings
  useEffect(() => { if (!auth?.user.is_seller) call('/app-config').then(setCfg).catch(() => setCfg({ seller_signup: true })); }, [auth?.user.is_seller]);
  if (auth?.user.is_seller) return <Seller nav={nav} auth={auth} setAsBuyer={setAsBuyer} />;
  const signIn = () => { if (auth) onLogout(); nav.go('auth', { mode: 'login' }); }; // a buyer signs out first, to use a seller account
  return (
    <Screen>
      <ScrollView showsVerticalScrollIndicator={false}>
        <View style={{ backgroundColor: '#FFF1E8', borderRadius: 24, padding: 22, marginTop: 8, overflow: 'hidden' }}>
          <View style={{ position: 'absolute', top: -40, right: -30, width: 150, height: 150, borderRadius: 75, backgroundColor: GOLD, opacity: 0.14 }} />
          <View style={{ width: 56, height: 56, borderRadius: 16, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="storefront" size={28} color="#fff" /></View>
          <Text style={{ color: INK, fontSize: 26, fontWeight: '900', marginTop: 16 }}>Sell on Peyton Ghalib</Text>
          <Text style={{ color: '#4B5563', marginTop: 6, lineHeight: 21 }}>Run your store from your phone.</Text>
        </View>

        <Text style={{ fontSize: 17, fontWeight: '800', color: INK, marginTop: 22, marginBottom: 6 }}>What you can do in the app</Text>
        {CAN.map(([icon, t, d]) => (
          <View key={t} style={{ ...card, flexDirection: 'row', alignItems: 'center', padding: 14, marginTop: 8 }}>
            <View style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={22} color={GOLD} /></View>
            <View style={{ flex: 1, marginLeft: 12 }}>
              <Text style={{ color: INK, fontWeight: '800' }}>{t}</Text>
              <Text style={{ color: MUTED, marginTop: 2, lineHeight: 18 }}>{d}</Text>
            </View>
          </View>
        ))}

        {cfg?.seller_signup ? <Btn label="Open seller sign-up" onPress={() => Linking.openURL(`${WEB}/sell/signup`)} /> : null}
        <Btn label={auth ? 'Sign in with a seller account' : 'Sign in'} solid={!cfg?.seller_signup} onPress={signIn} />
      </ScrollView>
    </Screen>
  );
}

const TOOLS = [['sorders', 'Orders', 'receipt-outline', '#FFF1E8'], ['payments', 'Payments', 'wallet-outline', '#E6F3E3'], ['analytics', 'Analytics', 'bar-chart-outline', '#E7EEF5'], ['messages', 'Messages', 'chatbubbles-outline', '#F1E9F7']];

function Seller({ nav, auth, setAsBuyer }) {
  const { items, err, more, reload, refreshing, refresh } = usePaged('/seller/listings', auth.token);
  const [edit, setEdit] = useState(null); // { id, price, stock }
  const [saveErr, setSaveErr] = useState('');
  const save = async () => {
    try {
      await call(`/seller/listings/${edit.id}`, { method: 'PATCH', body: { price: edit.price, stock: edit.stock } }, auth.token);
      setEdit(null); setSaveErr(''); reload();
    } catch (e) { setSaveErr(e.message); }
  };
  const header = (
    <View>
      <Head title="Seller hub" sub={`Welcome back, ${auth.user.name?.split(' ')[0] || 'seller'}`} />
      <Pressable onPress={() => setAsBuyer(true)} style={{ alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#FFF1E8', borderRadius: 20, paddingHorizontal: 14, paddingVertical: 8, marginBottom: 12 }}>
        <Ionicons name="swap-horizontal" size={16} color={GOLD} /><Text style={{ color: GOLD, fontWeight: '800' }}>Switch to buyer mode</Text>
      </Pressable>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
        {TOOLS.map(([k, n, icon, tint]) => (
          <Pressable key={k} onPress={() => nav.go(k)} style={({ pressed }) => ({ ...card, opacity: pressed ? 0.85 : 1, width: '48%', flexGrow: 1, padding: 14, flexDirection: 'row', alignItems: 'center', gap: 10 })}>
            <View style={{ width: 42, height: 42, borderRadius: 12, backgroundColor: tint, alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={22} color={GOLD} /></View>
            <Text style={{ color: INK, fontWeight: '800', fontSize: 15 }}>{n}</Text>
          </Pressable>
        ))}
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 22, marginBottom: 8 }}>
        <Text style={{ fontSize: 18, fontWeight: '800', color: INK }}>Your listings</Text>
        <Pressable onPress={() => Linking.openURL(`${WEB}/seller`)} hitSlop={8}><Text style={{ color: GOLD, fontWeight: '800' }}>+ Add on website</Text></Pressable>
      </View>
      <Err>{err || saveErr}</Err>
    </View>
  );
  return (
    <Screen>
      <FlatList data={items || []} keyExtractor={(p) => String(p.id)} ListHeaderComponent={header} onEndReached={more} refreshing={refreshing} onRefresh={refresh} showsVerticalScrollIndicator={false}
        ListEmptyComponent={items ? <Empty icon="pricetags-outline" title="No listings yet" text="Add your first listing on the website and it will show up here." label="Open seller centre" onPress={() => Linking.openURL(`${WEB}/seller`)} /> : <ActivityIndicator color={GOLD} style={{ marginTop: 30 }} />}
        ListFooterComponent={items?.length ? <Text style={{ color: MUTED, textAlign: 'center', marginVertical: 14, fontSize: 12 }}>To add or fully edit listings, use the website.</Text> : null}
        renderItem={({ item }) => {
          const live = item.status === 'approved' && item.active;
          const low = item.stock <= 3;
          return (
            <View style={{ ...card, padding: 12, marginBottom: 10 }}>
              <View style={{ flexDirection: 'row', alignItems: 'center' }}>
                <Thumb uri={item.image} size={64} />
                <View style={{ flex: 1, marginLeft: 12 }}>
                  <Text numberOfLines={2} style={{ color: INK, fontWeight: '600', lineHeight: 19 }}>{item.name}</Text>
                  <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 6, flexWrap: 'wrap' }}>
                    <Text style={{ color: GOLD, fontWeight: '800', fontSize: 16 }}>{money(item.price)}</Text>
                    <Chip text={`Stock ${item.stock}`} bg={low ? '#FEE2E2' : '#F3F4F6'} fg={low ? '#B91C1C' : '#4B5563'} />
                    <Chip text={item.status === 'approved' ? (item.active ? 'Live' : 'Not on sale') : item.status} bg={live ? '#DCFCE7' : '#FFEDD5'} fg={live ? '#15803D' : '#C2410C'} />
                  </View>
                </View>
                {edit?.id !== item.id ? <Pressable onPress={() => setEdit({ id: item.id, price: String(item.price), stock: String(item.stock) })} hitSlop={8} style={{ width: 38, height: 38, borderRadius: 19, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name="create-outline" size={20} color={GOLD} /></Pressable> : null}
              </View>
              {edit?.id === item.id ? (
                <View style={{ marginTop: 6 }}>
                  <View style={{ flexDirection: 'row', gap: 10 }}>
                    <View style={{ flex: 1 }}><Text style={{ color: MUTED, fontSize: 12, marginTop: 8 }}>Price ($)</Text><TextInput value={edit.price} onChangeText={(v) => setEdit({ ...edit, price: v })} keyboardType="decimal-pad" placeholder="Price" style={{ ...inputStyle, marginTop: 4 }} /></View>
                    <View style={{ flex: 1 }}><Text style={{ color: MUTED, fontSize: 12, marginTop: 8 }}>Stock</Text><TextInput value={edit.stock} onChangeText={(v) => setEdit({ ...edit, stock: v })} keyboardType="number-pad" placeholder="Stock" style={{ ...inputStyle, marginTop: 4 }} /></View>
                  </View>
                  <View style={{ flexDirection: 'row', gap: 10 }}>
                    <View style={{ flex: 1 }}><Btn label="Cancel" solid={false} onPress={() => setEdit(null)} /></View>
                    <View style={{ flex: 1 }}><Btn label="Save" onPress={save} /></View>
                  </View>
                </View>
              ) : null}
            </View>
          );
        }} />
    </Screen>
  );
}

export function SellerOrders({ nav, auth }) {
  const [tab, setTab] = useState('pending');
  const { items, err, more, reload, refreshing, refresh } = usePaged(`/seller/orders?tab=${tab}`, auth.token);
  const [form, setForm] = useState(null); // { id, carrier, tracking }
  const [actErr, setActErr] = useState('');
  const act = async (path, body) => {
    try { await call(path, { method: 'POST', body }, auth.token); setForm(null); setActErr(''); reload(); } catch (e) { setActErr(e.message); }
  };
  const empty = { pending: 'No orders waiting to ship.', shipped: 'Nothing is on its way right now.', delivered: 'No delivered orders yet.' }[tab];
  return (
    <Screen>
      <Back onPress={nav.back} label="Seller" />
      <Head title="Orders" sub="Ship what is paid, track what is on the way." />
      <Seg tabs={[['pending', 'To ship'], ['shipped', 'Shipped'], ['delivered', 'Delivered']]} value={tab} onPick={setTab} />
      <Err>{err || actErr}</Err>
      {!items ? <ActivityIndicator color={GOLD} style={{ marginTop: 20 }} /> : (
        <FlatList data={items} keyExtractor={(s) => String(s.id)} onEndReached={more} refreshing={refreshing} onRefresh={refresh} showsVerticalScrollIndicator={false}
          ListEmptyComponent={<Empty icon="cube-outline" text={empty} />}
          renderItem={({ item }) => (
            <View style={{ ...card, padding: 14, marginBottom: 10 }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
                <Text style={{ color: INK, fontWeight: '800' }}>{item.order}</Text>
                <Text style={{ color: MUTED, fontSize: 12 }}>{item.date}</Text>
              </View>
              <View style={{ marginTop: 8 }}>{item.items.map((i, n) => <Text key={n} style={{ color: INK, marginTop: 2 }}>{i.qty} × {i.name}</Text>)}</View>
              <View style={{ height: 1, backgroundColor: '#F3F4F6', marginVertical: 10 }} />
              <View style={{ flexDirection: 'row', gap: 8 }}><Ionicons name="location-outline" size={18} color={GOLD} /><Text style={{ flex: 1, color: '#4B5563', lineHeight: 19 }}>{item.ship_to}</Text></View>
              <View style={{ flexDirection: 'row', gap: 8, marginTop: 6 }}><Ionicons name="call-outline" size={18} color={GOLD} /><Text style={{ color: '#4B5563' }}>{item.phone}</Text></View>
              {item.tracking ? <View style={{ flexDirection: 'row', gap: 8, marginTop: 6 }}><Ionicons name="cube-outline" size={18} color={GOLD} /><Text style={{ color: INK }}>{item.carrier}: {item.tracking}</Text></View> : null}
              <View style={{ backgroundColor: '#FFF7ED', borderRadius: 10, padding: 10, marginTop: 12, flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text style={{ color: MUTED }}>You earn</Text><Text style={{ color: GOLD, fontWeight: '900', fontSize: 16 }}>{money(item.net)}</Text>
              </View>
              {tab === 'pending' && form?.id !== item.id ? <Btn label="Mark as shipped" onPress={() => setForm({ id: item.id, carrier: 'USPS', tracking: '' })} /> : null}
              {tab === 'pending' && form?.id === item.id ? (
                <>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 12 }} contentContainerStyle={{ gap: 8 }}>
                    {['USPS', 'UPS', 'FedEx', 'DHL', 'Other'].map((c) => (
                      <Pressable key={c} onPress={() => setForm({ ...form, carrier: c })} style={{ paddingHorizontal: 16, paddingVertical: 8, borderRadius: 20, backgroundColor: form.carrier === c ? GOLD : '#fff', borderWidth: 1, borderColor: form.carrier === c ? GOLD : '#E5E7EB' }}>
                        <Text style={{ color: form.carrier === c ? '#fff' : INK, fontWeight: '600' }}>{c}</Text>
                      </Pressable>
                    ))}
                  </ScrollView>
                  <TextInput placeholder="Tracking number" placeholderTextColor="#9CA3AF" autoCapitalize="characters" value={form.tracking} onChangeText={(t) => setForm({ ...form, tracking: t })} style={inputStyle} />
                  <View style={{ flexDirection: 'row', gap: 10 }}>
                    <View style={{ flex: 1 }}><Btn label="Cancel" solid={false} onPress={() => setForm(null)} /></View>
                    <View style={{ flex: 1.4 }}><Btn label="Confirm shipment" onPress={() => act(`/seller/orders/${item.id}/ship`, { carrier: form.carrier, tracking: form.tracking })} /></View>
                  </View>
                </>
              ) : null}
              {tab === 'shipped' ? <Btn label="Mark as delivered" onPress={() => act(`/seller/orders/${item.id}/delivered`)} /> : null}
            </View>
          )} />
      )}
    </Screen>
  );
}

const Line = ({ icon, text }) => text ? <View style={{ flexDirection: 'row', gap: 8, marginTop: 8, alignItems: 'flex-start' }}><Ionicons name={icon} size={16} color="rgba(255,255,255,0.85)" /><Text style={{ color: 'rgba(255,255,255,0.9)', fontSize: 12.5, flex: 1, lineHeight: 17 }}>{text}</Text></View> : null;
const PayRow = ({ a, b, c, last }) => (
  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 12, borderBottomWidth: last ? 0 : 1, borderBottomColor: '#F3F4F6' }}>
    <View style={{ flex: 1, paddingRight: 8 }}><Text style={{ color: INK, fontWeight: '600' }}>{a}</Text>{b ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>{b}</Text> : null}</View>
    <Text style={{ color: INK, fontWeight: '800' }}>{c}</Text>
  </View>
);

export function Payments({ nav, auth }) {
  const [d, setD] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => { call('/seller/payments', {}, auth.token).then(setD).catch((e) => setErr(e.message)); }, []);
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }} showsVerticalScrollIndicator={false}>
        <Back onPress={nav.back} label="Seller" />
        <Head title="Payments" sub="Your payouts and what is coming next." />
        {err ? <Err>{err}</Err> : !d ? <ActivityIndicator color={GOLD} /> : (
          <>
            <View style={{ backgroundColor: GOLD, borderRadius: 22, padding: 20, overflow: 'hidden' }}>
              <View style={{ position: 'absolute', top: -50, right: -40, width: 170, height: 170, borderRadius: 85, backgroundColor: '#fff', opacity: 0.12 }} />
              <Text style={{ color: 'rgba(255,255,255,0.85)', fontSize: 13, fontWeight: '600' }}>{d.nextLabel}</Text>
              <Text style={{ color: '#fff', fontSize: 38, fontWeight: '900', marginTop: 4 }}>{d.nextAmount}</Text>
              <Text style={{ color: '#fff', fontWeight: '600' }}>{d.nextTo}</Text>
              <View style={{ height: 1, backgroundColor: 'rgba(255,255,255,0.25)', marginTop: 14 }} />
              <Line icon="time-outline" text={d.holdLine} />
              <Line icon="business-outline" text={d.bankLine} />
            </View>
            <View style={{ ...card, padding: 16, marginTop: 14 }}>
              <Text style={{ fontSize: 17, fontWeight: '800', color: INK }}>Upcoming</Text>
              {d.payoutsUpcoming.length ? d.payoutsUpcoming.map((u, i) => <PayRow key={i} a={u.d} b={u.t} c={u.v} last={i === d.payoutsUpcoming.length - 1} />) : <Text style={{ color: MUTED, marginTop: 8 }}>Nothing upcoming.</Text>}
            </View>
            <View style={{ ...card, padding: 16, marginTop: 12 }}>
              <Text style={{ fontSize: 17, fontWeight: '800', color: INK }}>History</Text>
              {d.payoutsHist.length ? d.payoutsHist.map((h, i) => <PayRow key={i} a={h.d} b={h.s} c={h.v} last={i === d.payoutsHist.length - 1} />) : <Text style={{ color: MUTED, marginTop: 8 }}>No payouts yet.</Text>}
            </View>
            <Text style={{ color: MUTED, textAlign: 'center', marginTop: 16, fontSize: 12 }}>Bank details are managed on the website.</Text>
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

export function Analytics({ nav, auth }) {
  const [d, setD] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => { call('/seller/analytics', {}, auth.token).then(setD).catch((e) => setErr(e.message)); }, []);
  const max = d ? Math.max(1, ...d.bars.map((b) => b.h)) : 1;
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }} showsVerticalScrollIndicator={false}>
        <Back onPress={nav.back} label="Seller" />
        <Head title="Analytics" sub="How your store is doing." />
        {err ? <Err>{err}</Err> : !d ? <ActivityIndicator color={GOLD} /> : (
          <>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
              {d.kpis.map((k) => (
                <View key={k.title} style={{ ...card, width: '48%', flexGrow: 1, padding: 14, borderLeftWidth: 4, borderLeftColor: GOLD }}>
                  <Text style={{ color: MUTED, fontSize: 12, fontWeight: '600' }}>{k.title}</Text>
                  <Text style={{ fontSize: 24, fontWeight: '900', color: INK, marginTop: 4 }}>{k.value}</Text>
                  {k.note ? <Text style={{ color: MUTED, fontSize: 12, marginTop: 2 }}>{k.note}</Text> : null}
                </View>
              ))}
            </View>
            <View style={{ ...card, padding: 16, marginTop: 14 }}>
              <Text style={{ fontSize: 17, fontWeight: '800', color: INK }}>Sales, last 30 days</Text>
              <View style={{ height: 130, flexDirection: 'row', alignItems: 'flex-end', gap: 3, marginTop: 14 }}>
                {d.bars.map((b, i) => <View key={i} style={{ flex: 1, height: Math.max(3, (b.h / max) * 130), borderTopLeftRadius: 3, borderTopRightRadius: 3, backgroundColor: i === d.bars.length - 1 ? GOLD : '#FED7AA' }} />)}
              </View>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginTop: 6 }}><Text style={{ color: MUTED, fontSize: 11 }}>30 days ago</Text><Text style={{ color: MUTED, fontSize: 11 }}>Today</Text></View>
            </View>
            <View style={{ ...card, padding: 16, marginTop: 12 }}>
              <Text style={{ fontSize: 17, fontWeight: '800', color: INK }}>Low stock</Text>
              {d.lowStock.length ? d.lowStock.map((l, i) => (
                <View key={i} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, borderTopWidth: i ? 1 : 0, borderTopColor: '#F3F4F6', marginTop: i ? 0 : 6 }}>
                  <Ionicons name="alert-circle-outline" size={20} color="#B91C1C" />
                  <Text numberOfLines={1} style={{ flex: 1, color: INK }}>{l.name}</Text><Text style={{ color: '#B91C1C', fontWeight: '800' }}>{l.left}</Text>
                </View>
              )) : <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 8 }}><Ionicons name="checkmark-circle" size={20} color="#15803D" /><Text style={{ color: '#15803D', fontWeight: '600' }}>All good, nothing is running low.</Text></View>}
            </View>
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}
