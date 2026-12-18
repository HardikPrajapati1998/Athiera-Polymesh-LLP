import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Text, TouchableOpacity, View } from 'react-native';
import { Badge, Check, DateField, EmptyState, Field, Notice, SearchBox, Select, Sheet, errorMessage } from '../components.js';
import { useTheme } from '../theme.js';
import ScanButton from './CodeScanner.js';
import { ERP_API, humanize, statusTone, toQuery } from './data.js';

export const StatusPill = ({ status }) => (status ? <Badge tone={statusTone(status)}>{humanize(status)}</Badge> : null);

/** Searchable picker for a lookup resource; the server returns at most 100 matches, so it searches as you type. */
export function LookupField({ api, label, required, value, resource, initialLabel, error, onChange }) {
    const { colors } = useTheme();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [options, setOptions] = useState(null);
    const [problem, setProblem] = useState('');
    const [chosen, setChosen] = useState(initialLabel ? { id: value, label: initialLabel } : null);
    const empty = value === '' || value === null || value === undefined;
    const shown = empty ? null : chosen && String(chosen.id) === String(value) ? chosen.label : `#${value}`;

    useEffect(() => {
        if (empty || (chosen && String(chosen.id) === String(value))) return undefined;
        let current = true;
        api.request(`${ERP_API}/lookups/${resource}?${toQuery({ 'ids[]': value })}`)
            .then((response) => { if (current && response.data?.[0]) setChosen(response.data[0]); }).catch(() => {});
        return () => { current = false; };
    }, [api, resource, value]);

    useEffect(() => {
        if (!open) return undefined;
        let current = true;
        const handle = setTimeout(() => {
            api.request(`${ERP_API}/lookups/${resource}?${toQuery({ search: search.trim() })}`)
                .then((response) => { if (current) { setOptions(response.data ?? []); setProblem(''); } })
                .catch((exception) => { if (current) { setOptions([]); setProblem(errorMessage(exception)); } });
        }, search ? 300 : 0);
        return () => { current = false; clearTimeout(handle); };
    }, [api, resource, open, search]);

    function pick(option) {
        setChosen(option);
        onChange(option ? option.id : '');
        setOpen(false);
    }

    const row = { paddingVertical: 14, borderBottomWidth: 1, borderBottomColor: colors.border };

    return <View>
        {label ? <Text style={{ fontSize: 13, fontWeight: '600', color: colors.text, marginBottom: 6 }}>{label}{required ? <Text style={{ color: colors.danger }}> *</Text> : null}</Text> : null}
        <TouchableOpacity accessibilityRole="button" accessibilityLabel={label} onPress={() => { setSearch(''); setOptions(null); setOpen(true); }}
            style={{ height: 50, borderWidth: 1, borderColor: error ? colors.danger : colors.border, borderRadius: 14, backgroundColor: colors.surface, paddingHorizontal: 14, flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <Text style={{ flex: 1, fontSize: 15, color: shown ? colors.text : colors.muted }} numberOfLines={1}>{shown ?? 'Select'}</Text>
            <Text style={{ color: colors.muted }}>▾</Text>
        </TouchableOpacity>
        {error ? <Text style={{ color: colors.danger, fontSize: 12, marginTop: 4 }}>{error}</Text> : null}
        {open ? <Sheet visible title={label ?? 'Select'} onClose={() => setOpen(false)}>
            <SearchBox placeholder="Search…" value={search} onChangeText={setSearch} />
            <Notice>{problem}</Notice>
            <View>
                {!required && !empty ? <TouchableOpacity onPress={() => pick(null)} style={row}><Text style={{ color: colors.danger, fontWeight: '700' }}>Clear selection</Text></TouchableOpacity> : null}
                {(options ?? []).map((option) => <TouchableOpacity key={option.id} onPress={() => pick(option)} style={row}>
                    <Text style={{ color: String(option.id) === String(value) ? colors.primary : colors.text, fontSize: 15 }}>{option.label}</Text>
                </TouchableOpacity>)}
            </View>
            {options === null ? <ActivityIndicator /> : options.length === 0 && !problem ? <EmptyState title="Nothing found" /> : null}
        </Sheet> : null}
    </View>;
}

/** One form control rendered from a catalog field definition. */
export function ErpField({ api, field, value, error, initialLabel, onChange }) {
    const set = (next) => onChange(field.name, next);
    if (field.type === 'checkbox') return <Check checked={Boolean(value)} onChange={set} label={field.label} />;
    if (field.type === 'lookup') return <LookupField api={api} label={field.label} required={field.required} value={value} resource={field.lookup} initialLabel={initialLabel} error={error} onChange={set} />;
    if (field.type === 'select') {
        const options = [...(field.required ? [] : [{ value: '', label: '— None —' }]), ...(field.choices ?? []).map((choice) => ({ value: choice, label: humanize(choice) }))];
        return <View><Select label={field.label} required={field.required} value={value ?? ''} options={options} onChange={set} />{error ? <Notice>{error}</Notice> : null}</View>;
    }
    if (field.type === 'date' || field.type === 'datetime-local') return <DateField label={field.label} required={field.required} mode={field.type === 'date' ? 'date' : 'datetime'} value={value} error={error} onChange={set} />;
    const numeric = field.type === 'number' || field.type === 'integer';
    const signed = numeric && (field.min === null || field.min === undefined || field.min < 0);
    const input = <Field label={field.label} required={field.required} error={error} value={value === null || value === undefined ? '' : String(value)} maxLength={field.max && !numeric ? field.max : undefined}
        onChangeText={(text) => set(field.upper ? text.toUpperCase() : text)} multiline={field.type === 'textarea'} {...(field.type === 'textarea' ? { textAlignVertical: 'top' } : {})}
        keyboardType={numeric ? (signed ? 'numbers-and-punctuation' : field.type === 'integer' ? 'number-pad' : 'decimal-pad') : 'default'}
        autoCapitalize={field.upper ? 'characters' : 'sentences'} />;
    return field.scan ? <View style={{ gap: 8 }}>{input}<ScanButton onScanned={set} /></View> : input;
}
