import { Ionicons } from '@expo/vector-icons';
import { Modal, Pressable, Text, View } from 'react-native';
import { Btn, GOLD, INK, MUTED, NAVY } from './common';

const PERKS = [
  ['bag-check-outline', 'Order updates', 'Paid, shipped, out for delivery, delivered.'],
  ['chatbubble-ellipses-outline', 'New messages', 'Replies from sellers and buyers, and offers.'],
  ['pricetag-outline', 'Bids and offers', 'Outbid alerts and when you win.'],
];

/** Asks nicely before the phone's own permission box appears. `blocked`: the phone already refused, so send them to Settings. */
export default function NotifySheet({ visible, blocked, onAllow, onLater }) {
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onLater}>
      <View style={{ flex: 1, backgroundColor: 'rgba(15,23,42,0.55)', justifyContent: 'flex-end' }}>
        <View style={{ backgroundColor: '#fff', borderTopLeftRadius: 28, borderTopRightRadius: 28, overflow: 'hidden', width: '100%', maxWidth: 560, alignSelf: 'center' }}>
          <View style={{ backgroundColor: '#FFF1E8', alignItems: 'center', paddingTop: 28, paddingBottom: 22, overflow: 'hidden' }}>
            <View style={{ position: 'absolute', top: -40, right: -30, width: 140, height: 140, borderRadius: 70, backgroundColor: GOLD, opacity: 0.14 }} />
            <View style={{ position: 'absolute', bottom: -50, left: -30, width: 120, height: 120, borderRadius: 60, backgroundColor: NAVY, opacity: 0.06 }} />
            <View style={{ width: 76, height: 76, borderRadius: 24, backgroundColor: GOLD, alignItems: 'center', justifyContent: 'center', shadowColor: GOLD, shadowOpacity: 0.4, shadowRadius: 14, shadowOffset: { width: 0, height: 6 }, elevation: 6 }}>
              <Ionicons name="notifications" size={38} color="#fff" />
            </View>
            <Text style={{ color: INK, fontSize: 22, fontWeight: '900', marginTop: 16 }}>Stay in the loop</Text>
            <Text style={{ color: '#4B5563', marginTop: 4, textAlign: 'center', paddingHorizontal: 30 }}>Turn on notifications so you never miss what matters.</Text>
          </View>
          <View style={{ padding: 20, paddingBottom: 30 }}>
            {PERKS.map(([icon, t, d]) => (
              <View key={t} style={{ flexDirection: 'row', alignItems: 'center', marginBottom: 14 }}>
                <View style={{ width: 42, height: 42, borderRadius: 13, backgroundColor: '#FFF1E8', alignItems: 'center', justifyContent: 'center' }}><Ionicons name={icon} size={21} color={GOLD} /></View>
                <View style={{ flex: 1, marginLeft: 12 }}>
                  <Text style={{ color: INK, fontWeight: '800' }}>{t}</Text>
                  <Text style={{ color: MUTED, fontSize: 13, marginTop: 1 }}>{d}</Text>
                </View>
              </View>
            ))}
            <Btn label={blocked ? 'Open Settings' : 'Turn on notifications'} onPress={onAllow} />
            <Pressable onPress={onLater} hitSlop={8} style={{ alignItems: 'center', paddingVertical: 14 }}><Text style={{ color: MUTED, fontWeight: '700' }}>Not now</Text></Pressable>
            {blocked ? <Text style={{ color: MUTED, fontSize: 12, textAlign: 'center' }}>Notifications are off for this app. Turn them on in Settings.</Text> : null}
          </View>
        </View>
      </View>
    </Modal>
  );
}
