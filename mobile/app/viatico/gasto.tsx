import { Ionicons } from "@expo/vector-icons";
import { useLocalSearchParams, useRouter } from "expo-router";
import { useCallback, useState } from "react";
import { Image, Pressable, StyleSheet, Text, TextInput, View } from "react-native";
import { ADVANCE_CATEGORIES, RECEIPT_TYPES } from "../../src/config";
import { addAdvanceExpense } from "../../src/data/actions";
import { attachToIncident, capturePhoto, type Photo } from "../../src/data/evidence";
import { getAssignment } from "../../src/data/repository";
import { money } from "../../src/format";
import { useApp, useLocal } from "../../src/state/AppProvider";
import { colors, font, radius, space } from "../../src/theme";
import type { Assignment } from "../../src/types";
import { Button, Screen, styles as ui } from "../../src/ui/components";

export default function AdvanceExpenseScreen() {
  const params = useLocalSearchParams<{ assignment: string; advance: string }>();
  const router = useRouter();
  const { online, touch, sync, notify } = useApp();
  const assignment = useLocal(useCallback(() => getAssignment(params.assignment), [params.assignment]), null as Assignment | null);
  const advance = assignment?.cash_advances?.find((row) => row.id === params.advance) ?? null;

  const [category, setCategory] = useState<string>(ADVANCE_CATEGORIES[0]);
  const [amount, setAmount] = useState("");
  const [description, setDescription] = useState("");
  const [receipt, setReceipt] = useState<string | null>(null);
  const [series, setSeries] = useState("");
  const [supplier, setSupplier] = useState("");
  const [photo, setPhoto] = useState<Photo | null>(null);
  const [busy, setBusy] = useState(false);
  const value = Number(amount.replace(",", "."));
  const valid = Number.isFinite(value) && value > 0;

  async function takeReceipt() {
    const shot = await capturePhoto();
    if (shot === "denied") notify("Permite el uso de la cámara para fotografiar el comprobante.");
    else if (shot !== "cancelled") setPhoto(shot);
  }

  async function submit() {
    if (!advance || !valid) return;
    setBusy(true);
    try {
      await addAdvanceExpense(params.assignment, advance.id, { category, amount: Math.round(value * 100) / 100, description: description.trim(), receipt_type: receipt, series_number: series.trim(), supplier_name: supplier.trim() }, online, photo ? (db, actionId) => attachToIncident(db, params.assignment, actionId, [photo]) : undefined);
      touch();
      void sync();
      notify(online ? "Gasto registrado en tu viático." : "Gasto guardado. Se enviará al recuperar la conexión.");
      router.back();
    } finally {
      setBusy(false);
    }
  }

  if (!advance) {
    return (
      <Screen>
        <Text style={ui.muted}>Este viático ya no está abierto o no es tuyo.</Text>
      </Screen>
    );
  }

  return (
    <Screen>
      <Text style={ui.body}>
        {advance.code} · {advance.purpose}
      </Text>
      <Text style={ui.muted}>Te quedan {money(advance.balance, advance.currency)} por rendir.</Text>

      <Label text="Categoría" />
      <View style={styles.wrap}>
        {ADVANCE_CATEGORIES.map((item) => (
          <Chip key={item} label={item} selected={category === item} onPress={() => setCategory(item)} />
        ))}
      </View>

      <Label text={`Monto (${advance.currency === "USD" ? "US$" : "S/"})`} />
      <TextInput value={amount} onChangeText={setAmount} keyboardType="decimal-pad" placeholder="0.00" placeholderTextColor={colors.fg3} style={styles.input} testID="advance-amount" />

      <Label text="Detalle" />
      <TextInput value={description} onChangeText={setDescription} placeholder="12 boletos de ingreso" placeholderTextColor={colors.fg3} style={styles.input} maxLength={200} />

      <Label text="Comprobante" />
      <View style={styles.wrap}>
        {RECEIPT_TYPES.map((item) => (
          <Chip key={item.value} label={item.label} selected={receipt === item.value} onPress={() => setReceipt(receipt === item.value ? null : item.value)} />
        ))}
      </View>
      {receipt ? (
        <>
          <TextInput value={series} onChangeText={setSeries} placeholder="Serie y número" placeholderTextColor={colors.fg3} style={styles.input} maxLength={40} />
          <TextInput value={supplier} onChangeText={setSupplier} placeholder="Proveedor" placeholderTextColor={colors.fg3} style={styles.input} maxLength={150} />
        </>
      ) : null}

      {photo ? (
        <Pressable onPress={() => setPhoto(null)} accessibilityRole="button" accessibilityLabel="Quitar foto" style={styles.thumbWrap}>
          <Image source={{ uri: photo.uri }} style={styles.thumb} />
          <View style={styles.thumbRemove}>
            <Ionicons name="close" size={14} color={colors.white} />
          </View>
        </Pressable>
      ) : (
        <Button label="Foto del comprobante" icon="camera-outline" variant="ghost" onPress={() => void takeReceipt()} />
      )}

      <Button testID="advance-submit" label={online ? "Registrar gasto" : "Guardar y enviar luego"} icon="checkmark-circle-outline" onPress={() => void submit()} busy={busy} disabled={!valid} />
    </Screen>
  );
}

function Label({ text }: { text: string }) {
  return <Text style={styles.label}>{text}</Text>;
}

function Chip({ label, selected, onPress }: { label: string; selected: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} accessibilityRole="radio" accessibilityState={{ selected }} style={[styles.chip, selected && styles.chipOn]}>
      <Text style={[styles.chipText, selected && styles.chipTextOn]} numberOfLines={1}>
        {label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  label: { fontSize: font.small, fontWeight: "700", color: colors.fg2, marginTop: space.sm },
  wrap: { flexDirection: "row", flexWrap: "wrap", gap: space.sm },
  chip: { borderWidth: 1, borderColor: colors.line, backgroundColor: colors.surface, borderRadius: radius.pill, paddingHorizontal: space.md, paddingVertical: 10, maxWidth: "100%" },
  chipOn: { backgroundColor: colors.accentSoft, borderColor: colors.accent },
  chipText: { fontSize: font.small, color: colors.fg2, fontWeight: "600" },
  chipTextOn: { color: colors.accent },
  input: { minHeight: 52, borderRadius: radius.control, borderWidth: 1, borderColor: colors.line, backgroundColor: colors.surface, paddingHorizontal: space.md, fontSize: 16, color: colors.fg },
  thumbWrap: { width: 96, height: 96, borderRadius: radius.control, overflow: "hidden" },
  thumb: { width: "100%", height: "100%" },
  thumbRemove: { position: "absolute", top: 4, right: 4, width: 22, height: 22, borderRadius: 11, backgroundColor: "rgba(0,0,0,0.55)", alignItems: "center", justifyContent: "center" },
});
