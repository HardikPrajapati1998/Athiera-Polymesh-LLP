import React, { useRef, useState } from 'react';
import { Text, TouchableOpacity, View } from 'react-native';
import { Button, Card, Notice, Select } from '../components.js';
import { useTheme } from '../theme.js';
import { clean, humanize } from './data.js';
import { ErpField } from './fields.js';
import { Result, useCall } from './panels.js';

const STAGE_OUTPUT = { extrusion: 'bobbins', weaving: 'rolls', stitching: 'output', packing: 'bales' };
const STAGE_SOURCE = { extrusion: 'lot', weaving: 'bobbin', stitching: 'roll', packing: 'stitched' };
const SOURCE_LOOKUP = { lot: 'lots', bobbin: 'bobbins', roll: 'fabric-rolls', stitched: 'production-entries' };

const num = (name, label) => ({ name, label, type: 'number' });
const text = (name, label) => ({ name, label, type: 'text' });
const look = (name, label, lookup, extra = {}) => ({ name, label, type: 'lookup', lookup, ...extra });

const HEADER_FIELDS = [
    look('work_order_id', 'Work order', 'work-orders', { required: true }), look('machine_id', 'Machine', 'machines'), look('shift_id', 'Shift', 'shifts'), look('operator_id', 'Operator', 'employees'),
    { name: 'entry_date', label: 'Date', type: 'date', required: true }, num('run_minutes', 'Run minutes'), num('downtime_minutes', 'Downtime minutes'),
];
const OUTPUT_FIELDS = {
    bobbins: [num('net_kg', 'Net kg'), text('bobbin_no', 'Bobbin no. (auto)'), num('denier', 'Denier'), text('colour', 'Colour')],
    rolls: [num('meters', 'Meters'), num('net_kg', 'Net kg'), text('roll_no', 'Roll no. (auto)'), num('width_cm', 'Width cm')],
    bales: [num('bag_count', 'Bags'), num('net_kg', 'Net kg'), num('gross_kg', 'Gross kg'), text('bale_no', 'Bale no. (auto)')],
};
const INPUT_FIELDS = (type) => [look('id', 'Source', SOURCE_LOOKUP[type]), num('qty_kg', 'Qty kg'), num('qty_pcs', 'Qty pcs')];
const WASTAGE_FIELDS = [look('reason_code_id', 'Reason', 'reason-codes'), num('qty_kg', 'Qty kg')];

const newRow = () => ({ key: `${Date.now()}-${Math.random()}` });
const newKey = () => `mobile-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
const today = () => { const now = new Date(); return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const values = ({ key, ...row }) => clean(row);

function Repeater({ api, title, rows, setRows, fields }) {
    const { colors } = useTheme();
    return <View style={{ gap: 10 }}>
        <Text style={{ color: colors.text, fontSize: 15, fontWeight: '800' }}>{title}</Text>
        {rows.map((row, index) => <Card key={row.key} style={{ gap: 12 }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
                <Text style={{ color: colors.muted, fontWeight: '700' }}>#{index + 1}</Text>
                <TouchableOpacity accessibilityRole="button" accessibilityLabel={`Remove ${title} ${index + 1}`} onPress={() => setRows(rows.filter((item) => item.key !== row.key))}><Text style={{ color: colors.danger, fontWeight: '700' }}>Remove</Text></TouchableOpacity>
            </View>
            {fields.map((field) => <ErpField key={field.name} api={api} field={field} value={row[field.name] ?? ''} onChange={(name, value) => setRows(rows.map((item) => (item.key === row.key ? { ...item, [name]: value } : item)))} />)}
        </Card>)}
        <Button small variant="secondary" title="+ Add" onPress={() => setRows([...rows, newRow()])} />
    </View>;
}

/** Shop-floor entry: consume inputs, record outputs per stage and wastage; saves a draft, then submit and verify post stock. */
export default function ProductionEntry({ api, permissions }) {
    const [header, setHeader] = useState({ entry_date: today() });
    const [stage, setStage] = useState('extrusion');
    const [inputs, setInputs] = useState([newRow()]);
    const [outputs, setOutputs] = useState([]);
    const [wastages, setWastages] = useState([]);
    const [saved, setSaved] = useState(0);
    const [notice, setNotice] = useState('');
    const [state, call] = useCall(api);
    /** Kept until a save succeeds, so a retry after a dropped connection cannot create a second entry. */
    const idempotencyKey = useRef(newKey());
    const outputKey = STAGE_OUTPUT[stage];
    const source = STAGE_SOURCE[stage];

    function reset(nextStage = stage) {
        setStage(nextStage);
        setInputs([newRow()]);
        setOutputs([]);
        setWastages([]);
    }

    function build() {
        const { output_pcs: pieces, output_kg: kilograms, ...rest } = header;
        const body = { ...clean(rest), idempotency_key: idempotencyKey.current };
        body.inputs = inputs.map((row) => ({ ...values(row), type: source })).filter((row) => row.id);
        if (outputKey === 'output') {
            body.output_pcs = pieces ? Number(pieces) : null;
            body.output_kg = kilograms ? Number(kilograms) : null;
        } else if (outputs.length) {
            body[outputKey] = outputs.map(values);
        }
        body.wastages = wastages.map(values);
        return body;
    }

    async function save(then) {
        setNotice('');
        const response = await call('production-entries', { method: 'POST', body: JSON.stringify(build()) });
        if (!response) return;
        idempotencyKey.current = newKey();
        const id = response.data?.id;
        const submitted = then && id ? await call(`production-entries/${id}/${then}`, { method: 'POST' }) : null;
        setNotice(submitted ? 'Entry saved and submitted.' : then ? 'Draft saved, but it could not be submitted. Submit it from Entries.' : 'Draft saved.');
        setHeader({ entry_date: header.entry_date, shift_id: header.shift_id });
        reset();
        setSaved((count) => count + 1);
    }

    const field = (definition) => <ErpField key={`${definition.name}-${saved}`} api={api} field={definition} value={header[definition.name] ?? ''} onChange={(name, value) => setHeader((current) => ({ ...current, [name]: value }))} />;

    return <View style={{ gap: 12 }}>
        <Card style={{ gap: 12 }}>
            <Select label="Stage" value={stage} options={Object.keys(STAGE_OUTPUT).map((name) => ({ value: name, label: humanize(name) }))} onChange={reset} />
            {HEADER_FIELDS.map(field)}
        </Card>
        <Repeater key={`inputs-${stage}`} api={api} title="Inputs consumed" rows={inputs} setRows={setInputs} fields={INPUT_FIELDS(source)} />
        {outputKey === 'output'
            ? <Card style={{ gap: 12 }}>{[num('output_pcs', 'Stitched pieces'), num('output_kg', 'Output kg')].map(field)}</Card>
            : <Repeater key={`outputs-${stage}`} api={api} title={`Output ${outputKey}`} rows={outputs} setRows={setOutputs} fields={OUTPUT_FIELDS[outputKey]} />}
        <Repeater api={api} title="Wastage" rows={wastages} setRows={setWastages} fields={WASTAGE_FIELDS} />
        <Button title="Save draft" busy={state.busy} onPress={() => save(null)} />
        {permissions.includes('erp.production-entries.update') ? <Button variant="secondary" title="Save and submit" disabled={state.busy} onPress={() => save('submit')} /> : null}
        <Notice tone="success">{notice}</Notice>
        <Result state={state} title="Saved entry" />
    </View>;
}
