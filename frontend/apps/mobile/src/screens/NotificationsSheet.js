import React, { useEffect, useState } from 'react';
import { ActivityIndicator, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { Button, Card, EmptyState, Notice, Sheet, errorMessage } from '../components.js';
import { useStyles } from '../theme.js';

export default function NotificationsSheet({ api, visible, onClose, onUnreadChange }) {
    const s = useStyles((c) => StyleSheet.create({
        message: { color: c.text, fontSize: 14 },
        time: { color: c.muted, fontSize: 12, marginTop: 4 },
        dot: { width: 8, height: 8, borderRadius: 4, marginTop: 6 },
        row: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
        markRead: { color: c.primary, fontWeight: '700', fontSize: 12 },
    }));
    const [items, setItems] = useState([]);
    const [unread, setUnread] = useState(0);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (!visible) return undefined;
        let current = true;
        setLoading(true);
        api.request('/api/v1/notifications?per_page=6')
            .then((response) => {
                if (!current) return;
                setItems(response.data?.data ?? []);
                setUnread(response.unread_count ?? 0);
                onUnreadChange?.(response.unread_count ?? 0);
                setError('');
            })
            .catch((exception) => { if (current) { setItems([]); setError(errorMessage(exception)); } })
            .finally(() => { if (current) setLoading(false); });
        return () => { current = false; };
    }, [api, visible]);

    async function markRead(id) {
        try {
            await api.request(`/api/v1/notifications/${id}/read`, { method: 'PATCH' });
            setItems((current) => current.map((item) => (item.id === id ? { ...item, read_at: new Date().toISOString() } : item)));
            const next = Math.max(0, unread - 1);
            setUnread(next);
            onUnreadChange?.(next);
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    async function markAllRead() {
        try {
            await api.request('/api/v1/notifications/read-all', { method: 'PATCH' });
            setItems((current) => current.map((item) => ({ ...item, read_at: new Date().toISOString() })));
            setUnread(0);
            onUnreadChange?.(0);
        } catch (exception) {
            setError(errorMessage(exception));
        }
    }

    return <Sheet visible={visible} title={`Notifications${unread ? ` (${unread})` : ''}`} onClose={onClose}>
        <Notice>{error}</Notice>
        {unread > 0 ? <Button small variant="secondary" title="Mark all read" onPress={markAllRead} /> : null}
        {loading ? <ActivityIndicator style={{ margin: 16 }} /> : null}
        {!loading && items.length === 0 && !error ? <EmptyState title="You're all caught up" description="New ERP updates will appear here." /> : null}
        {items.map((item) => <Card key={item.id}>
            <View style={s.row}>
                <View style={[s.dot, { backgroundColor: item.read_at ? '#CBD5E1' : '#4F46E5' }]} />
                <View style={{ flex: 1 }}>
                    <Text style={s.message}>{item.data?.message ?? item.data?.title ?? item.type.split('\\').pop()}</Text>
                    <Text style={s.time}>{new Date(item.created_at).toLocaleString()}</Text>
                </View>
                {!item.read_at ? <TouchableOpacity accessibilityLabel="Mark notification as read" onPress={() => markRead(item.id)}><Text style={s.markRead}>Mark read</Text></TouchableOpacity> : null}
            </View>
        </Card>)}
    </Sheet>;
}
