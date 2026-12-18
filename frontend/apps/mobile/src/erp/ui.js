import React from 'react';
import { ScrollView, Text, TouchableOpacity, View } from 'react-native';
import NavIcon from '../NavIcon.js';
import { useTheme } from '../theme.js';

/** Section bar: back arrow, title and an optional primary "Create" button. */
export function TopBar({ title, onBack, onCreate, createLabel = 'Create' }) {
    const { colors } = useTheme();
    return <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
        {onBack ? <TouchableOpacity accessibilityRole="button" accessibilityLabel="Back" onPress={onBack} hitSlop={10} style={{ width: 32, height: 36, justifyContent: 'center' }}><NavIcon name="back" color={colors.text} size={22} strokeWidth={2} /></TouchableOpacity> : null}
        <Text style={{ flex: 1, color: colors.text, fontSize: 22, fontWeight: '800' }} numberOfLines={1}>{title}</Text>
        {onCreate ? <TouchableOpacity accessibilityRole="button" onPress={onCreate} style={{ flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: colors.primary, borderRadius: 12, paddingHorizontal: 16, height: 42 }}>
            <Text style={{ color: '#fff', fontSize: 20, lineHeight: 22, fontWeight: '500' }}>+</Text>
            <Text style={{ color: '#fff', fontSize: 15, fontWeight: '700' }}>{createLabel}</Text>
        </TouchableOpacity> : null}
    </View>;
}

/** Square funnel button that opens the extra filters; shows a dot when one is applied. */
export function FilterButton({ active, onPress }) {
    const { colors } = useTheme();
    return <TouchableOpacity accessibilityRole="button" accessibilityLabel="Filters" onPress={onPress} style={{ width: 50, height: 50, borderRadius: 14, borderWidth: 1, borderColor: active ? colors.primary : colors.border, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' }}>
        <NavIcon name="filter" color={active ? colors.primary : colors.textSecondary} size={22} strokeWidth={1.8} />
        {active ? <View style={{ position: 'absolute', top: 10, right: 10, width: 8, height: 8, borderRadius: 4, backgroundColor: colors.primary }} /> : null}
    </TouchableOpacity>;
}

/** Pill row such as All / Pending / Completed. `options` is a list of `{ value, label }`. */
export function StatusChips({ options, value, onChange }) {
    const { colors } = useTheme();
    return <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingVertical: 2 }}>
        {options.map((option) => {
            const on = option.value === value;
            return <TouchableOpacity key={option.value} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={() => onChange(option.value)} style={{ borderRadius: 999, paddingHorizontal: 18, height: 38, justifyContent: 'center', backgroundColor: on ? colors.primary : colors.surface, borderWidth: 1, borderColor: on ? colors.primary : colors.border }}>
                <Text style={{ color: on ? '#fff' : colors.textSecondary, fontWeight: '700', fontSize: 14 }}>{option.label}</Text>
            </TouchableOpacity>;
        })}
    </ScrollView>;
}
