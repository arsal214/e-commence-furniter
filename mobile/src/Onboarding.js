import { useEffect, useRef, useState } from 'react';
import { Animated, Image, Pressable, Text, View, useWindowDimensions } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { GOLD, MUTED, NAVY, call } from './common';

// Slides up and fades in, one after another.
function Rise({ i, children, style }) {
  const v = useRef(new Animated.Value(0)).current;
  useEffect(() => { Animated.timing(v, { toValue: 1, duration: 600, delay: i * 140, useNativeDriver: true }).start(); }, []);
  return <Animated.View style={[style, { opacity: v, transform: [{ translateY: v.interpolate({ inputRange: [0, 1], outputRange: [28, 0] }) }] }]}>{children}</Animated.View>;
}

// The CTA: compact pill with a gently pulsing glow and an arrow that nudges forward, so it reads as tappable.
function Cta({ onPress }) {
  const t = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    const loop = Animated.loop(Animated.sequence([Animated.timing(t, { toValue: 1, duration: 900, useNativeDriver: true }), Animated.timing(t, { toValue: 0, duration: 900, useNativeDriver: true })]));
    loop.start();
    return () => loop.stop();
  }, []);
  return (
    <View style={{ alignItems: 'center' }}>
      <Animated.View pointerEvents="none" style={{ position: 'absolute', width: 230, height: 50, borderRadius: 25, backgroundColor: GOLD, opacity: t.interpolate({ inputRange: [0, 1], outputRange: [0.28, 0] }), transform: [{ scaleX: t.interpolate({ inputRange: [0, 1], outputRange: [1, 1.22] }) }, { scaleY: t.interpolate({ inputRange: [0, 1], outputRange: [1, 1.5] }) }] }} />
      <Pressable onPress={onPress} accessibilityRole="button" style={({ pressed }) => ({ opacity: pressed ? 0.9 : 1, transform: [{ scale: pressed ? 0.96 : 1 }], backgroundColor: GOLD, borderRadius: 25, height: 50, width: 230, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, elevation: 6, shadowColor: GOLD, shadowOpacity: 0.35, shadowRadius: 10, shadowOffset: { width: 0, height: 5 } })}>
        <Text style={{ color: '#fff', fontWeight: '800', fontSize: 15, letterSpacing: 2.5 }}>DISCOVER</Text>
        <Animated.View style={{ transform: [{ translateX: t.interpolate({ inputRange: [0, 1], outputRange: [0, 5] }) }] }}><Ionicons name="arrow-forward" size={18} color="#fff" /></Animated.View>
      </Pressable>
    </View>
  );
}

/** First-launch welcome. onDone('start') or onDone('login'). */
export default function Onboarding({ onDone }) {
  const { width: w, height: h } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const [pics, setPics] = useState([]);
  useEffect(() => { call('/products?page=1').then((r) => setPics(r.data.filter((p) => p.image).slice(0, 3).map((p) => p.image))).catch(() => {}); }, []);

  const area = Math.min(h * 0.42, 380);
  const cw = Math.min((w - 56) / 3, 150);
  const cards = [{ k: 0, hh: 0.72, rot: '-7deg' }, { k: 1, hh: 1, rot: '0deg' }, { k: 2, hh: 0.8, rot: '7deg' }];

  return (
    <View style={{ flex: 1, backgroundColor: '#fff', paddingTop: insets.top }}>
      <View pointerEvents="none" style={{ position: 'absolute', top: insets.top + 24, left: 0, right: 0, alignItems: 'center' }}>
        {[0, 1, 2].map((n) => <Text key={n} style={{ fontSize: 84, lineHeight: 92, fontWeight: '900', color: '#F1F2F4', letterSpacing: 2 }}>PEYTON</Text>)}
      </View>

      <Rise i={1} style={{ height: area, flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'center', gap: 10, marginTop: 28 }}>
        {cards.map(({ k, hh, rot }) => (
          <View key={k} style={{ width: cw, height: area * hh * 0.9, borderRadius: 20, borderWidth: 4, borderColor: '#fff', backgroundColor: k === 1 ? GOLD : '#FFE4D2', overflow: 'hidden', transform: [{ rotate: rot }], elevation: 6, shadowColor: '#111827', shadowOpacity: 0.18, shadowRadius: 12, shadowOffset: { width: 0, height: 6 } }}>
            {pics[k] ? <Image source={{ uri: pics[k] }} style={{ width: '100%', height: '100%' }} resizeMode="cover" /> : <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}><Ionicons name="bag-handle-outline" size={36} color="#fff" /></View>}
          </View>
        ))}
      </Rise>

      <Rise i={2} style={{ marginTop: -18 }}>
        <View style={{ backgroundColor: NAVY, width: w + 40, alignSelf: 'center', paddingVertical: 14, transform: [{ rotate: '-4deg' }], alignItems: 'center' }}>
          <Text style={{ color: '#fff', fontSize: Math.min(34, w / 11), fontWeight: '900', letterSpacing: 1 }}>BE THE CENTER</Text>
        </View>
        <Text style={{ textAlign: 'center', color: NAVY, fontSize: Math.min(30, w / 12.5), fontWeight: '900', letterSpacing: 1, marginTop: 14 }}>OF <Text style={{ color: GOLD }}>EVERY STORE</Text></Text>
        <Text style={{ textAlign: 'center', color: MUTED, marginTop: 8, paddingHorizontal: 36, lineHeight: 20 }}>Shop from independent sellers, track every order, or open your own store.</Text>
      </Rise>

      <View style={{ flex: 1 }} />
      <Rise i={3} style={{ paddingHorizontal: 24, paddingBottom: insets.bottom + 20 }}>
        <Cta onPress={() => onDone('start')} />
        <Pressable onPress={() => onDone('login')} hitSlop={10} style={{ marginTop: 16 }}>
          <Text style={{ color: MUTED, textAlign: 'center', fontSize: 14 }}>Already have an account? <Text style={{ color: GOLD, fontWeight: '800' }}>Sign in</Text></Text>
        </Pressable>
        <Text style={{ color: '#9CA3AF', textAlign: 'center', fontSize: 11.5, marginTop: 14 }}>Secure checkout  ·  Order tracking  ·  Open your own store</Text>
      </Rise>
    </View>
  );
}
