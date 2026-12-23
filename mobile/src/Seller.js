import { useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Image, Linking, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { SafeAreaView, Back, BG, Btn, Err, GOLD, INK, MUTED, Title, WEB, call, inputStyle, money, usePaged } from './common';

const Screen = ({ children }) => <SafeAreaView style={{ flex: 1, backgroundColor: BG, padding: 16 }}>{children}</SafeAreaView>;

/** The Sell tab: sellers get their tools; everyone else is pointed to seller sign-up on the website. */
export function Sell({ nav, auth }) {
  if (auth?.user.is_seller) return <Seller nav={nav} auth={auth} />;
  return (
    <Screen>
      <Title>Sell on PeytonGhalib</Title>
      <Text style={{ color: INK, lineHeight: 20 }}>Open a store to list items, ship orders and get paid. Sign-up happens on our website (business, ID and bank details).</Text>
      <Btn label="Open seller sign-up" onPress={() => Linking.openURL(`${WEB}/sell/signup`)} />
      {auth ? <Text style={{ color: MUTED, marginTop: 10 }}>A seller account is separate from your shopping account, so use a different email. Already approved? Sign out and sign in with your seller email.</Text>
        : <Btn label="Already a seller? Sign in" solid={false} onPress={() => nav.go('auth', { mode: 'login' })} />}
    </Screen>
  );
}

function Seller({ nav, auth }) {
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
      <Title>Selling</Title>
      <View style={{ flexDirection: 'row', gap: 8 }}>
        {[['sorders', 'Orders'], ['payments', 'Payments'], ['analytics', 'Analytics'], ['messages', 'Messages']].map(([k, n]) => (
          <Pressable key={k} onPress={() => nav.go(k)} style={{ flex: 1, padding: 10, borderRadius: 10, borderWidth: 1.5, borderColor: GOLD, alignItems: 'center' }}>
            <Text style={{ color: GOLD, fontWeight: '700', fontSize: 12 }}>{n}</Text>
          </Pressable>
        ))}
      </View>
      <Text style={{ fontSize: 18, fontWeight: '700', color: INK, marginTop: 16, marginBottom: 6 }}>Listings</Text>
      <Err>{err || saveErr}</Err>
    </View>
  );
  return (
    <Screen>
      <FlatList data={items || []} keyExtractor={(p) => String(p.id)} ListHeaderComponent={header} onEndReached={more} refreshing={refreshing} onRefresh={refresh}
        ListEmptyComponent={items ? <Text>No listings yet. Add them on the website.</Text> : <ActivityIndicator color={GOLD} />}
        ListFooterComponent={<Text style={{ color: MUTED, textAlign: 'center', marginVertical: 10 }}>To add or fully edit listings, use the website.</Text>}
        renderItem={({ item }) => (
          <View style={{ backgroundColor: '#fff', borderRadius: 10, padding: 10, marginBottom: 8 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center' }}>
              {item.image ? <Image source={{ uri: item.image }} style={{ width: 60, height: 60, borderRadius: 8 }} /> : null}
              <View style={{ flex: 1, marginLeft: 10 }}>
                <Text numberOfLines={2} style={{ color: INK }}>{item.name}</Text>
                <Text style={{ color: GOLD, fontWeight: '700' }}>{money(item.price)} - stock {item.stock}</Text>
                <Text style={{ color: item.status === 'approved' && item.active ? 'green' : '#C2410C', fontSize: 12 }}>{item.status === 'approved' ? (item.active ? 'Live' : 'Not on sale') : item.status}</Text>
              </View>
              {edit?.id !== item.id ? <Pressable onPress={() => setEdit({ id: item.id, price: String(item.price), stock: String(item.stock) })}><Text style={{ color: GOLD, fontWeight: '700' }}>Edit</Text></Pressable> : null}
            </View>
            {edit?.id === item.id ? (
              <>
                <TextInput value={edit.price} onChangeText={(v) => setEdit({ ...edit, price: v })} keyboardType="decimal-pad" placeholder="Price" style={inputStyle} />
                <TextInput value={edit.stock} onChangeText={(v) => setEdit({ ...edit, stock: v })} keyboardType="number-pad" placeholder="Stock" style={inputStyle} />
                <Btn label="Save price & stock" onPress={save} />
                <Btn label="Cancel" solid={false} onPress={() => setEdit(null)} />
              </>
            ) : null}
          </View>
        )} />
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
  return (
    <Screen>
      <Back onPress={nav.back} />
      <Title>Seller orders</Title>
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 8 }}>
        {[['pending', 'To ship'], ['shipped', 'Shipped'], ['delivered', 'Delivered']].map(([k, n]) => (
          <Pressable key={k} onPress={() => setTab(k)} style={{ paddingHorizontal: 14, paddingVertical: 8, borderRadius: 20, backgroundColor: tab === k ? GOLD : '#fff', borderWidth: 1, borderColor: GOLD }}>
            <Text style={{ color: tab === k ? '#fff' : INK }}>{n}</Text>
          </Pressable>
        ))}
      </View>
      <Err>{err || actErr}</Err>
      {!items ? <ActivityIndicator color={GOLD} /> : (
        <FlatList data={items} keyExtractor={(s) => String(s.id)} onEndReached={more} refreshing={refreshing} onRefresh={refresh} ListEmptyComponent={<Text>Nothing here.</Text>}
          renderItem={({ item }) => (
            <View style={{ backgroundColor: '#fff', borderRadius: 10, padding: 12, marginBottom: 8 }}>
              <Text style={{ color: INK, fontWeight: '700' }}>{item.order} - {item.date}</Text>
              {item.items.map((i, n) => <Text key={n} style={{ color: INK }}>{i.qty} x {i.name}</Text>)}
              <Text style={{ color: MUTED, marginTop: 4 }}>{item.ship_to}</Text>
              <Text style={{ color: MUTED }}>Phone: {item.phone}</Text>
              <Text style={{ color: GOLD, fontWeight: '800' }}>You earn {money(item.net)}</Text>
              {item.tracking ? <Text style={{ color: INK }}>{item.carrier}: {item.tracking}</Text> : null}
              {tab === 'pending' && form?.id !== item.id ? <Btn label="Mark as shipped" onPress={() => setForm({ id: item.id, carrier: 'USPS', tracking: '' })} /> : null}
              {tab === 'pending' && form?.id === item.id ? (
                <>
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginTop: 8 }} contentContainerStyle={{ gap: 8 }}>
                    {['USPS', 'UPS', 'FedEx', 'DHL', 'Other'].map((c) => (
                      <Pressable key={c} onPress={() => setForm({ ...form, carrier: c })} style={{ paddingHorizontal: 12, paddingVertical: 6, borderRadius: 16, backgroundColor: form.carrier === c ? GOLD : '#fff', borderWidth: 1, borderColor: GOLD }}>
                        <Text style={{ color: form.carrier === c ? '#fff' : INK }}>{c}</Text>
                      </Pressable>
                    ))}
                  </ScrollView>
                  <TextInput placeholder="Tracking number" autoCapitalize="characters" value={form.tracking} onChangeText={(t) => setForm({ ...form, tracking: t })} style={inputStyle} />
                  <Btn label="Confirm shipment" onPress={() => act(`/seller/orders/${item.id}/ship`, { carrier: form.carrier, tracking: form.tracking })} />
                  <Btn label="Cancel" solid={false} onPress={() => setForm(null)} />
                </>
              ) : null}
              {tab === 'shipped' ? <Btn label="Mark as delivered" onPress={() => act(`/seller/orders/${item.id}/delivered`)} /> : null}
            </View>
          )} />
      )}
    </Screen>
  );
}


export function Payments({ nav, auth }) {
  const [d, setD] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => { call('/seller/payments', {}, auth.token).then(setD).catch((e) => setErr(e.message)); }, []);
  const row = (a, b, c, k) => <View key={k} style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 6 }}><View style={{ flex: 1 }}><Text style={{ color: INK }}>{a}</Text>{b ? <Text style={{ color: '#6B7280', fontSize: 12 }}>{b}</Text> : null}</View><Text style={{ color: INK, fontWeight: '700' }}>{c}</Text></View>;
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Pressable onPress={nav.back}><Text style={{ color: GOLD, fontWeight: '700' }}>{'<'} Seller</Text></Pressable>
        <Text style={{ fontSize: 24, fontWeight: '800', color: INK, marginVertical: 12 }}>Payments</Text>
        {err ? <Text style={{ color: 'crimson' }}>{err}</Text> : !d ? <ActivityIndicator color={GOLD} /> : (
          <>
            <View style={{ backgroundColor: '#fff', borderRadius: 12, padding: 16 }}>
              <Text style={{ color: '#6B7280', fontSize: 12 }}>{d.nextLabel}</Text>
              <Text style={{ fontSize: 28, fontWeight: '800', color: GOLD }}>{d.nextAmount}</Text>
              <Text style={{ color: INK }}>{d.nextTo}</Text>
              <Text style={{ color: '#6B7280', marginTop: 8, fontSize: 12 }}>{d.holdLine}</Text>
              <Text style={{ color: '#6B7280', fontSize: 12 }}>{d.bankLine}</Text>
            </View>
            <Text style={{ fontSize: 18, fontWeight: '700', color: INK, marginTop: 16 }}>Upcoming</Text>
            {d.payoutsUpcoming.length ? d.payoutsUpcoming.map((u, i) => row(u.d, u.t, u.v, i)) : <Text style={{ color: '#6B7280' }}>Nothing upcoming.</Text>}
            <Text style={{ fontSize: 18, fontWeight: '700', color: INK, marginTop: 16 }}>History</Text>
            {d.payoutsHist.length ? d.payoutsHist.map((h, i) => row(h.d, h.s, h.v, i)) : <Text style={{ color: '#6B7280' }}>No payouts yet.</Text>}
            <Text style={{ color: '#6B7280', textAlign: 'center', marginTop: 16 }}>Bank details are managed on the website.</Text>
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
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: BG }}>
      <ScrollView contentContainerStyle={{ padding: 16 }}>
        <Pressable onPress={nav.back}><Text style={{ color: GOLD, fontWeight: '700' }}>{'<'} Seller</Text></Pressable>
        <Text style={{ fontSize: 24, fontWeight: '800', color: INK, marginVertical: 12 }}>Analytics</Text>
        {err ? <Text style={{ color: 'crimson' }}>{err}</Text> : !d ? <ActivityIndicator color={GOLD} /> : (
          <>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
              {d.kpis.map((k) => (
                <View key={k.title} style={{ width: '48%', backgroundColor: '#fff', borderRadius: 12, padding: 12 }}>
                  <Text style={{ color: '#6B7280', fontSize: 12 }}>{k.title}</Text>
                  <Text style={{ fontSize: 22, fontWeight: '800', color: GOLD }}>{k.value}</Text>
                  <Text style={{ color: INK, fontSize: 12 }}>{k.note}</Text>
                </View>
              ))}
            </View>
            <Text style={{ fontSize: 18, fontWeight: '700', color: INK, marginTop: 16, marginBottom: 8 }}>Sales, last 30 days</Text>
            <View style={{ height: 100, flexDirection: 'row', alignItems: 'flex-end', gap: 2, backgroundColor: '#fff', borderRadius: 10, padding: 8 }}>
              {d.bars.map((b, i) => <View key={i} style={{ flex: 1, height: b.h, backgroundColor: i === d.bars.length - 1 ? GOLD : '#E5E7EB' }} />)}
            </View>
            <Text style={{ fontSize: 18, fontWeight: '700', color: INK, marginTop: 16, marginBottom: 6 }}>Low stock</Text>
            {d.lowStock.length ? d.lowStock.map((l, i) => <Text key={i} style={{ color: INK, marginBottom: 4 }}>{l.name} - {l.left}</Text>) : <Text style={{ color: '#6B7280' }}>All good.</Text>}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}
