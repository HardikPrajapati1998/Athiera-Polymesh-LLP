import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert as NativeAlert, Keyboard, Modal, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Switch, Text, TextInput, TouchableOpacity, View } from 'react-native';
import { cardShadow, radius, overlayBottomInset, overlayTopInset, useStyles, useTheme } from './theme.js';

/**
 * Keyboard avoidance that works on Android (including edge-to-edge) and iOS, in screens and in modals.
 * It measures how much of the container the keyboard actually covers, so it never double-pads when the OS already resized the window,
 * then scrolls the focused field above the keyboard. Spread `containerProps` on the wrapping View and `scrollProps` on the ScrollView.
 */
const focusListeners = new Set();
/** Space (dp) kept visible under a focused field, enough for the button that follows it. */
const REVEAL_BELOW_FIELD = 110;
let currentReveal = REVEAL_BELOW_FIELD;

export function useKeyboardAvoid() {
    const containerRef = useRef(null);
    const scrollRef = useRef(null);
    const scrollY = useRef(0);
    const keyboardTop = useRef(null);
    const [padding, setPadding] = useState(0);

    const [keyboardVisible, setKeyboardVisible] = useState(false);

    /** Scrolls just far enough that the focused field, plus the action area below it, sits above the keyboard. */
    const scrollFocusedIntoView = useCallback(() => {
        if (keyboardTop.current === null) return;
        const focused = TextInput.State.currentlyFocusedInput?.();
        focused?.measureInWindow?.((x, y, width, height) => {
            if (keyboardTop.current === null) return;
            const overflow = y + height + currentReveal - keyboardTop.current;
            if (overflow > 0) scrollRef.current?.scrollTo({ y: scrollY.current + overflow, animated: true });
        });
    }, []);

    const recalculate = useCallback(() => {
        if (keyboardTop.current === null) return;
        containerRef.current?.measureInWindow?.((x, y, width, height) => {
            const covered = Math.max(0, Math.ceil(y + height - keyboardTop.current));
            setPadding((current) => (Math.abs(current - covered) < 2 ? current : covered));
            setTimeout(scrollFocusedIntoView, 60);
        });
    }, [scrollFocusedIntoView]);

    useEffect(() => {
        const showEvent = Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow';
        const hideEvent = Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide';
        const show = Keyboard.addListener(showEvent, (event) => {
            keyboardTop.current = event.endCoordinates.screenY;
            setKeyboardVisible(true);
            setTimeout(recalculate, Platform.OS === 'ios' ? 0 : 120);
        });
        const hide = Keyboard.addListener(hideEvent, () => {
            keyboardTop.current = null;
            setKeyboardVisible(false);
            setPadding(0);
        });
        const onFocus = () => setTimeout(scrollFocusedIntoView, 150);
        focusListeners.add(onFocus);
        return () => { show.remove(); hide.remove(); focusListeners.delete(onFocus); };
    }, [recalculate, scrollFocusedIntoView]);

    return {
        padding,
        extraBottom: keyboardVisible ? 320 : 0,
        containerProps: { ref: containerRef, collapsable: false, onLayout: recalculate },
        scrollProps: {
            ref: scrollRef,
            keyboardShouldPersistTaps: 'handled',
            keyboardDismissMode: Platform.OS === 'ios' ? 'interactive' : 'on-drag',
            scrollEventThrottle: 16,
            onScroll: (event) => { scrollY.current = event.nativeEvent.contentOffset.y; },
        },
    };
}

/** Full-height wrapper + ScrollView that keeps focused inputs and bottom buttons above the keyboard. */
export function KeyboardAwareScroll({ children, style, contentContainerStyle }) {
    const { padding, extraBottom, containerProps, scrollProps } = useKeyboardAvoid();
    return <View style={[{ flex: 1 }, style, { paddingBottom: padding }]} {...containerProps}>
        <ScrollView {...scrollProps} contentContainerStyle={[contentContainerStyle, { paddingBottom: extraBottom }]}>{children}</ScrollView>
    </View>;
}

const factory = (c) => StyleSheet.create({
    button: { height: 50, borderRadius: radius.md, backgroundColor: c.primary, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18 },
    buttonSmall: { height: 38, borderRadius: 10, paddingHorizontal: 12 },
    buttonSecondary: { backgroundColor: c.surface, borderWidth: 1, borderColor: c.border },
    buttonDanger: { backgroundColor: '#E11D48' },
    buttonGhost: { backgroundColor: 'transparent' },
    buttonText: { color: '#fff', fontSize: 15, fontWeight: '700' },
    buttonTextSmall: { fontSize: 13 },
    disabled: { opacity: 0.5 },
    card: { backgroundColor: c.surface, borderRadius: radius.lg, borderWidth: 1, borderColor: c.border, padding: 16, ...cardShadow },
    badge: { alignSelf: 'flex-start', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
    badgeText: { fontSize: 11, fontWeight: '700' },
    label: { fontSize: 13, fontWeight: '600', color: c.text, marginBottom: 6 },
    input: { height: 50, borderWidth: 1, borderColor: c.border, borderRadius: radius.md, backgroundColor: c.surface, paddingHorizontal: 14, color: c.text, fontSize: 15 },
    alert: { borderRadius: 12, padding: 12, overflow: 'hidden', fontSize: 13 },
    empty: { alignItems: 'center', padding: 32, gap: 6 },
    emptyTitle: { fontSize: 15, fontWeight: '700', color: c.text },
    muted: { color: c.muted, fontSize: 13, lineHeight: 19 },
    breadcrumb: { fontSize: 12, color: c.muted, marginBottom: 4 },
    pageTitle: { fontSize: 26, fontWeight: '800', color: c.text, letterSpacing: -0.5, marginBottom: 4 },
    selectBox: { height: 50, borderWidth: 1, borderColor: c.border, borderRadius: radius.md, backgroundColor: c.surface, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
    selectText: { color: c.text, fontSize: 15, flex: 1 },
    selectPlaceholder: { color: c.muted },
    backdrop: { flex: 1, backgroundColor: 'rgba(2, 8, 23, 0.5)', justifyContent: 'flex-end', paddingTop: overlayTopInset },
    pickerSheet: { backgroundColor: c.surface, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '80%', paddingBottom: 24 + overlayBottomInset },
    pickerTitle: { fontSize: 16, fontWeight: '800', color: c.text, padding: 18 },
    pickerOption: { paddingHorizontal: 18, paddingVertical: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', borderTopWidth: 1, borderTopColor: c.border },
    pickerOptionText: { color: c.text, fontSize: 15, flex: 1 },
    sheetSafe: { flex: 1, backgroundColor: c.page },
    sheetHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: 14, paddingTop: 14 + overlayTopInset, backgroundColor: c.surface, borderBottomWidth: 1, borderBottomColor: c.border },
    sheetClose: { width: 38, height: 38, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: c.surfaceMuted },
    sheetFooter: { flexDirection: 'row', gap: 12, padding: 14, paddingBottom: 18 + overlayBottomInset, backgroundColor: c.surface, borderTopWidth: 1, borderTopColor: c.border },
    sheetTitle: { fontSize: 17, fontWeight: '800', color: c.text, flex: 1, textAlign: 'center' },
    sheetAction: { color: c.primary, fontSize: 15, fontWeight: '700', minWidth: 64 },
    checkRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6 },
    checkBox: { width: 22, height: 22, borderRadius: 6, borderWidth: 1.5, borderColor: c.border, alignItems: 'center', justifyContent: 'center', backgroundColor: c.surface },
    checkBoxOn: { backgroundColor: c.primary, borderColor: c.primary },
    checkMark: { color: '#fff', fontSize: 14, fontWeight: '800' },
    checkLabel: { color: c.text, fontSize: 14, flex: 1 },
    checkText: { color: c.text, fontSize: 14, flexShrink: 1 },
    pager: { alignItems: 'center', gap: 10 },
    pagerRow: { flexDirection: 'row', alignItems: 'center', gap: 6, flexWrap: 'wrap', justifyContent: 'center' },
    pageBtn: { minWidth: 36, height: 36, borderRadius: 10, borderWidth: 1, borderColor: c.border, alignItems: 'center', justifyContent: 'center', backgroundColor: c.surface, paddingHorizontal: 8 },
    pageBtnOn: { backgroundColor: c.primary, borderColor: c.primary },
    pageText: { color: c.text, fontWeight: '700', fontSize: 13 },
    segment: { flexDirection: 'row', backgroundColor: c.surfaceMuted, borderRadius: 12, padding: 4 },
    segmentItem: { flex: 1, height: 38, borderRadius: 9, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' },
    segmentItemOn: { backgroundColor: c.surface },
    segmentText: { color: c.muted, fontWeight: '700', fontSize: 13 },
    segmentTextOn: { color: c.primary },
    chip: { borderRadius: 999, borderWidth: 1, borderColor: c.border, paddingHorizontal: 12, paddingVertical: 7, backgroundColor: c.surface },
    chipText: { color: c.textSecondary, fontSize: 12, fontWeight: '600' },
    row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
    dialogBackdrop: { flex: 1, backgroundColor: 'rgba(2, 8, 23, 0.55)', alignItems: 'center', justifyContent: 'center', padding: 28, paddingBottom: 28 + overlayBottomInset, paddingTop: 28 + overlayTopInset },
    dialog: { width: '100%', maxWidth: 360, backgroundColor: c.surface, borderRadius: 24, padding: 24, alignItems: 'center', gap: 8, borderWidth: 1, borderColor: c.border, ...cardShadow },
    dialogIcon: { width: 56, height: 56, borderRadius: 28, backgroundColor: c.surfaceMuted, alignItems: 'center', justifyContent: 'center', marginBottom: 6 },
    dialogTitle: { fontSize: 18, fontWeight: '800', color: c.text },
    dialogMessage: { fontSize: 14, color: c.muted, textAlign: 'center', lineHeight: 20, marginBottom: 14 },
    dialogActions: { flexDirection: 'row', gap: 12, alignSelf: 'stretch' },
});

export function Button({ title, onPress, disabled, busy, variant = 'primary', small, style }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    const filled = variant === 'primary' || variant === 'danger';
    const textColor = filled ? '#fff' : variant === 'ghost' ? colors.textSecondary : colors.text;
    return <TouchableOpacity accessibilityRole="button" disabled={disabled || busy} onPress={onPress} style={[s.button, small && s.buttonSmall, variant === 'secondary' && s.buttonSecondary, variant === 'ghost' && s.buttonGhost, variant === 'danger' && s.buttonDanger, (disabled || busy) && s.disabled, style]}>
        {busy ? <ActivityIndicator color={textColor} /> : <Text style={[s.buttonText, small && s.buttonTextSmall, { color: textColor }]}>{title}</Text>}
    </TouchableOpacity>;
}

export function Card({ children, style }) {
    const s = useStyles(factory);
    return <View style={[s.card, style]}>{children}</View>;
}

export function Badge({ children, tone = 'neutral' }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    const tones = {
        success: [colors.successSoft, colors.success],
        neutral: [colors.surfaceMuted, colors.muted],
        brand: [colors.primarySubtle, colors.primary],
        warning: [colors.warningSoft, colors.warning],
        danger: [colors.dangerSoft, colors.danger],
    };
    const [background, color] = tones[tone];
    return <View style={[s.badge, { backgroundColor: background }]}><Text style={[s.badgeText, { color }]}>{children}</Text></View>;
}

export function StatusBadge({ active }) {
    return <Badge tone={active ? 'success' : 'neutral'}>{active ? 'Active' : 'Inactive'}</Badge>;
}

export function Field({ label, required, error, style, editable = true, revealBelow = REVEAL_BELOW_FIELD, ...props }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    return <View style={style}>
        {label ? <Text style={s.label}>{label}{required ? <Text style={{ color: colors.danger }}> *</Text> : null}</Text> : null}
        <TextInput placeholderTextColor={colors.muted} editable={editable} style={[s.input, error && { borderColor: colors.danger }, !editable && { opacity: 0.6 }]} {...props} onFocus={(event) => { currentReveal = revealBelow; focusListeners.forEach((listener) => listener()); props.onFocus?.(event); }} />
        {error ? <Text style={{ color: colors.danger, fontSize: 12, marginTop: 4 }}>{error}</Text> : null}
    </View>;
}

export function SearchBox(props) {
    return <Field autoCapitalize="none" autoCorrect={false} {...props} />;
}

export function Notice({ tone = 'danger', children }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    if (!children) return null;
    const info = tone === 'info';
    const [background, color] = tone === 'success' ? [colors.successSoft, colors.success] : info ? [colors.primarySubtle, colors.primary] : [colors.dangerSoft, colors.danger];
    return <Text accessibilityRole="alert" style={[s.alert, { backgroundColor: background, color }]}>{children}</Text>;
}

export function EmptyState({ title, description }) {
    const s = useStyles(factory);
    return <View style={s.empty}><Text style={s.emptyTitle}>{title}</Text>{description ? <Text style={s.muted}>{description}</Text> : null}</View>;
}

export function PageHeading({ breadcrumb, title, description, action }) {
    const s = useStyles(factory);
    return <View style={{ marginBottom: 6 }}>
        {breadcrumb ? <Text style={s.breadcrumb}>{breadcrumb}</Text> : null}
        <View style={s.row}><Text style={[s.pageTitle, { flex: 1 }]}>{title}</Text>{action}</View>
        {description ? <Text style={s.muted}>{description}</Text> : null}
    </View>;
}

export function Check({ checked, onChange, label, disabled, children }) {
    const s = useStyles(factory);
    return <TouchableOpacity accessibilityRole="checkbox" accessibilityState={{ checked, disabled }} disabled={disabled} onPress={() => onChange(!checked)} style={[s.checkRow, disabled && s.disabled]}>
        <View style={[s.checkBox, checked && s.checkBoxOn]}>{checked ? <Text style={s.checkMark}>✓</Text> : null}</View>
        {children ?? <Text style={s.checkText}>{label}</Text>}
    </TouchableOpacity>;
}

export function ToggleRow({ label, value, onChange, disabled }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    return <View style={[s.row, { justifyContent: 'space-between', paddingVertical: 2 }]}><Text style={s.checkLabel}>{label}</Text><Switch value={value} disabled={disabled} onValueChange={onChange} trackColor={{ true: colors.primary }} /></View>;
}

/** Picker that opens a bottom sheet; `options` is [{ value, label }]. */
export function Select({ label, required, value, options, onChange, placeholder = 'Select', disabled }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    const [open, setOpen] = useState(false);
    const current = options.find((option) => String(option.value) === String(value));
    return <View>
        {label ? <Text style={s.label}>{label}{required ? <Text style={{ color: colors.danger }}> *</Text> : null}</Text> : null}
        <TouchableOpacity accessibilityRole="button" accessibilityLabel={label ?? placeholder} disabled={disabled} onPress={() => setOpen(true)} style={[s.selectBox, disabled && s.disabled]}>
            <Text style={[s.selectText, !current && s.selectPlaceholder]} numberOfLines={1}>{current?.label ?? placeholder}</Text>
            <Text style={{ color: colors.muted }}>▾</Text>
        </TouchableOpacity>
        <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
            <Pressable style={s.backdrop} onPress={() => setOpen(false)}>
                <Pressable style={s.pickerSheet} onPress={() => {}}>
                    <Text style={s.pickerTitle}>{label ?? placeholder}</Text>
                    <ScrollView>{options.map((option) => <TouchableOpacity key={String(option.value)} onPress={() => { onChange(option.value); setOpen(false); }} style={s.pickerOption}>
                        <Text style={s.pickerOptionText}>{option.label}</Text>{String(option.value) === String(value) ? <Text style={{ color: colors.primary, fontWeight: '800' }}>✓</Text> : null}
                    </TouchableOpacity>)}</ScrollView>
                </Pressable>
            </Pressable>
        </Modal>
    </View>;
}

/** Centered, themed confirmation dialog (used for the exit prompt). */
export function ConfirmDialog({ visible, icon = '👋', title, message, cancelLabel = 'Cancel', confirmLabel = 'Confirm', destructive = false, onCancel, onConfirm }) {
    const s = useStyles(factory);
    return <Modal visible={visible} transparent animationType="fade" statusBarTranslucent onRequestClose={onCancel}>
        <Pressable style={s.dialogBackdrop} onPress={onCancel}>
            <Pressable style={s.dialog} onPress={() => {}}>
                <View style={s.dialogIcon}><Text style={{ fontSize: 26 }}>{icon}</Text></View>
                <Text style={s.dialogTitle}>{title}</Text>
                <Text style={s.dialogMessage}>{message}</Text>
                <View style={s.dialogActions}>
                    <Button style={{ flex: 1 }} variant="secondary" title={cancelLabel} onPress={onCancel} />
                    <Button style={{ flex: 1 }} variant={destructive ? 'danger' : 'primary'} title={confirmLabel} onPress={onConfirm} />
                </View>
            </Pressable>
        </Pressable>
    </Modal>;
}

/** Full-screen form sheet: title bar with close, scrolling body, and a Cancel / Save footer when `onAction` is given. */
export function Sheet({ visible, title, onClose, children, actionLabel = 'Save', onAction, actionDisabled }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    const saving = typeof actionLabel === 'string' && actionLabel.endsWith('…');
    const { padding, extraBottom, containerProps, scrollProps } = useKeyboardAvoid();
    return <Modal visible={visible} animationType="slide" statusBarTranslucent onRequestClose={onClose}>
        <View style={[s.sheetSafe, { paddingBottom: padding }]} {...containerProps}>
            <View style={s.sheetHeader}>
                <TouchableOpacity accessibilityLabel="Close" onPress={onClose} style={s.sheetClose}><Text style={{ color: colors.textSecondary, fontSize: 18, fontWeight: '700' }}>✕</Text></TouchableOpacity>
                <Text style={s.sheetTitle} numberOfLines={1}>{title}</Text>
                <View style={{ width: 38, height: 38 }} />
            </View>
            <ScrollView {...scrollProps} contentContainerStyle={{ padding: 16, gap: 14, paddingBottom: 32 + (onAction ? 0 : overlayBottomInset) + extraBottom }}>{children}</ScrollView>
            {onAction ? <View style={s.sheetFooter}>
                <Button style={{ flex: 1 }} variant="secondary" title="Cancel" onPress={onClose} />
                <Button style={{ flex: 1 }} title={saving ? 'Saving…' : actionLabel} busy={saving} disabled={actionDisabled} onPress={onAction} />
            </View> : null}
        </View>
    </Modal>;
}

export function Segmented({ options, value, onChange }) {
    const s = useStyles(factory);
    return <View style={s.segment}>{options.map((option) => <TouchableOpacity key={option.value} onPress={() => onChange(option.value)} style={[s.segmentItem, value === option.value && s.segmentItemOn]}>
        <Text numberOfLines={1} style={[s.segmentText, value === option.value && s.segmentTextOn]}>{option.label}</Text>
    </TouchableOpacity>)}</View>;
}

export function Chip({ label, onPress }) {
    const s = useStyles(factory);
    return <TouchableOpacity onPress={onPress} style={s.chip}><Text style={s.chipText}>{label}</Text></TouchableOpacity>;
}

export function Pager({ page, lastPage, total, perPage, count, loading, onPage }) {
    const s = useStyles(factory);
    const numbers = [];
    for (let number = Math.max(1, page - 1); number <= Math.min(lastPage, page + 1); number += 1) numbers.push(number);
    const from = total && count ? (page - 1) * perPage + 1 : 0;
    return <View style={s.pager}>
        <Text style={s.muted}>{count ? `Showing ${from} to ${from + count - 1} of ${total} entries` : 'Showing 0 entries'}</Text>
        {lastPage > 1 ? <View style={s.pagerRow}>
            <TouchableOpacity accessibilityLabel="Previous page" disabled={page <= 1 || loading} onPress={() => onPage(page - 1)} style={[s.pageBtn, (page <= 1 || loading) && s.disabled]}><Text style={s.pageText}>‹</Text></TouchableOpacity>
            {numbers.map((number) => <TouchableOpacity key={number} disabled={loading} onPress={() => onPage(number)} style={[s.pageBtn, number === page && s.pageBtnOn]}><Text style={[s.pageText, number === page && { color: '#fff' }]}>{number}</Text></TouchableOpacity>)}
            <TouchableOpacity accessibilityLabel="Next page" disabled={page >= lastPage || loading} onPress={() => onPage(page + 1)} style={[s.pageBtn, (page >= lastPage || loading) && s.disabled]}><Text style={s.pageText}>›</Text></TouchableOpacity>
        </View> : null}
    </View>;
}

/** Compact "Rows per page" control, placed above a list. */
export function RowsPerPage({ perPage, onPerPage }) {
    const s = useStyles(factory);
    return <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
        <Text style={s.muted}>Rows per page</Text>
        <View style={{ width: 110 }}><Select value={perPage} onChange={onPerPage} options={[5, 10, 20, 25, 50, 100].map((size) => ({ value: size, label: String(size) }))} /></View>
    </View>;
}

/** Native confirmation dialog resolved as a promise. */
export function confirmAction({ title, message, confirmLabel = 'Confirm', destructive = false }) {
    return new Promise((resolve) => {
        NativeAlert.alert(title, message, [
            { text: 'Cancel', style: 'cancel', onPress: () => resolve(false) },
            { text: confirmLabel, style: destructive ? 'destructive' : 'default', onPress: () => resolve(true) },
        ], { cancelable: true, onDismiss: () => resolve(false) });
    });
}

export function errorMessage(exception) {
    return Object.values(exception?.errors ?? {}).flat()[0] ?? exception?.message ?? 'The request could not be completed.';
}

/** Small icon-like action used in list cards. */
export function ActionButton({ label, onPress, tone = 'default', disabled }) {
    const { colors } = useTheme();
    return <TouchableOpacity accessibilityRole="button" disabled={disabled} onPress={onPress} style={{ borderWidth: 1, borderColor: tone === 'danger' ? colors.danger : colors.border, borderRadius: 10, paddingHorizontal: 12, height: 36, alignItems: 'center', justifyContent: 'center', opacity: disabled ? 0.4 : 1 }}>
        <Text style={{ color: tone === 'danger' ? colors.danger : colors.primary, fontWeight: '700', fontSize: 13 }}>{label}</Text>
    </TouchableOpacity>;
}

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const pad = (number) => String(number).padStart(2, '0');
const isoDate = (year, month, day) => `${year}-${pad(month + 1)}-${pad(day)}`;

/**
 * Tap-to-pick calendar. `mode` is 'date' (YYYY-MM-DD), 'month' (YYYY-MM) or 'datetime' (YYYY-MM-DD HH:MM).
 * Works without a native date-picker package, so it behaves the same on Android and iOS.
 */
export function DateField({ label, required, value, onChange, mode = 'date', error, placeholder, disabled }) {
    const s = useStyles(factory);
    const { colors } = useTheme();
    const [open, setOpen] = useState(false);
    const text = String(value ?? '');
    const today = new Date();
    const parsed = /^(\d{4})-(\d{2})(?:-(\d{2}))?(?: (\d{2}):(\d{2}))?/.exec(text);
    const [view, setView] = useState({ year: today.getFullYear(), month: today.getMonth() });
    const [pickedDay, setPickedDay] = useState(null);
    const [time, setTime] = useState('09:00');

    function show() {
        if (disabled) return;
        setView(parsed ? { year: Number(parsed[1]), month: Number(parsed[2]) - 1 } : { year: today.getFullYear(), month: today.getMonth() });
        setPickedDay(parsed && parsed[3] ? isoDate(Number(parsed[1]), Number(parsed[2]) - 1, Number(parsed[3])) : null);
        setTime(parsed && parsed[4] ? `${parsed[4]}:${parsed[5]}` : '09:00');
        setOpen(true);
    }

    function commit(date, clock) {
        onChange(mode === 'datetime' ? `${date} ${clock}` : date);
        setOpen(false);
    }

    const first = new Date(view.year, view.month, 1).getDay();
    const days = new Date(view.year, view.month + 1, 0).getDate();
    const cells = [...Array(first).fill(null), ...Array.from({ length: days }, (_, index) => index + 1)];
    const selected = pickedDay ?? (parsed && parsed[3] ? isoDate(Number(parsed[1]), Number(parsed[2]) - 1, Number(parsed[3])) : null);
    const todayIso = isoDate(today.getFullYear(), today.getMonth(), today.getDate());
    const move = (months) => setView((current) => { const next = new Date(current.year, current.month + months, 1); return { year: next.getFullYear(), month: next.getMonth() }; });
    const validTime = /^([01]\d|2[0-3]):[0-5]\d$/.test(time);

    return <View>
        {label ? <Text style={s.label}>{label}{required ? <Text style={{ color: colors.danger }}> *</Text> : null}</Text> : null}
        <TouchableOpacity accessibilityRole="button" accessibilityLabel={label ?? 'Pick a date'} disabled={disabled} onPress={show} style={[s.selectBox, error && { borderColor: colors.danger }, disabled && s.disabled]}>
            <Text style={[s.selectText, !text && s.selectPlaceholder]} numberOfLines={1}>{text || placeholder || (mode === 'month' ? 'Select month' : mode === 'datetime' ? 'Select date and time' : 'Select date')}</Text>
            <Text style={{ fontSize: 16 }}>📅</Text>
        </TouchableOpacity>
        {error ? <Text style={{ color: colors.danger, fontSize: 12, marginTop: 4 }}>{error}</Text> : null}
        <Modal visible={open} transparent animationType="fade" onRequestClose={() => setOpen(false)}>
            <Pressable style={s.backdrop} onPress={() => setOpen(false)}>
                <Pressable style={[s.pickerSheet, { padding: 16, paddingBottom: 16 + overlayBottomInset, gap: 12, maxHeight: '100%' }]} onPress={() => {}}>
                    <View style={[s.row, { justifyContent: 'space-between' }]}>
                        <TouchableOpacity accessibilityLabel={mode === 'month' ? 'Previous year' : 'Previous month'} onPress={() => move(mode === 'month' ? -12 : -1)} style={s.pageBtn}><Text style={s.pageText}>‹</Text></TouchableOpacity>
                        <Text style={{ color: colors.text, fontWeight: '800', fontSize: 16 }}>{mode === 'month' ? view.year : `${MONTHS[view.month]} ${view.year}`}</Text>
                        <TouchableOpacity accessibilityLabel={mode === 'month' ? 'Next year' : 'Next month'} onPress={() => move(mode === 'month' ? 12 : 1)} style={s.pageBtn}><Text style={s.pageText}>›</Text></TouchableOpacity>
                    </View>
                    {mode !== 'month' ? <View style={[s.row, { justifyContent: 'space-between' }]}>
                        <TouchableOpacity onPress={() => move(-12)}><Text style={{ color: colors.primary, fontWeight: '700' }}>« Year</Text></TouchableOpacity>
                        <TouchableOpacity onPress={() => move(12)}><Text style={{ color: colors.primary, fontWeight: '700' }}>Year »</Text></TouchableOpacity>
                    </View> : null}
                    {mode === 'month' ? <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{MONTHS.map((name, index) => {
                        const on = parsed && Number(parsed[1]) === view.year && Number(parsed[2]) === index + 1;
                        return <TouchableOpacity key={name} onPress={() => { onChange(`${view.year}-${pad(index + 1)}`); setOpen(false); }} style={[s.pageBtn, { width: '31%', height: 44 }, on && s.pageBtnOn]}><Text style={[s.pageText, on && { color: '#fff' }]}>{name.slice(0, 3)}</Text></TouchableOpacity>;
                    })}</View> : <>
                        <View style={{ flexDirection: 'row' }}>{['S', 'M', 'T', 'W', 'T', 'F', 'S'].map((day, index) => <Text key={index} style={{ width: '14.28%', textAlign: 'center', color: colors.muted, fontWeight: '700', fontSize: 12 }}>{day}</Text>)}</View>
                        <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>{cells.map((day, index) => {
                            if (day === null) return <View key={`blank-${index}`} style={{ width: '14.28%', height: 42 }} />;
                            const iso = isoDate(view.year, view.month, day);
                            const on = iso === selected;
                            return <TouchableOpacity key={iso} accessibilityLabel={iso} onPress={() => (mode === 'datetime' ? setPickedDay(iso) : commit(iso))} style={{ width: '14.28%', height: 42, alignItems: 'center', justifyContent: 'center' }}>
                                <View style={{ width: 36, height: 36, borderRadius: 18, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? colors.primary : 'transparent', borderWidth: iso === todayIso && !on ? 1 : 0, borderColor: colors.primary }}>
                                    <Text style={{ color: on ? '#fff' : colors.text, fontWeight: on ? '800' : '500' }}>{day}</Text>
                                </View>
                            </TouchableOpacity>;
                        })}</View>
                    </>}
                    {mode === 'datetime' ? <Field label="Time (HH:MM, 24-hour)" value={time} onChangeText={setTime} placeholder="09:00" keyboardType="numbers-and-punctuation" error={validTime ? undefined : 'Use HH:MM, for example 14:30'} /> : null}
                    <View style={[s.row, { gap: 10 }]}>
                        {mode !== 'month' ? <Button style={{ flex: 1 }} small variant="secondary" title="Today" onPress={() => (mode === 'datetime' ? setPickedDay(todayIso) : commit(todayIso))} /> : null}
                        {!required ? <Button style={{ flex: 1 }} small variant="secondary" title="Clear" onPress={() => { onChange(''); setOpen(false); }} /> : null}
                        {mode === 'datetime' ? <Button style={{ flex: 1 }} small title="Done" disabled={!selected || !validTime} onPress={() => commit(selected, time)} /> : null}
                    </View>
                </Pressable>
            </Pressable>
        </Modal>
    </View>;
}
