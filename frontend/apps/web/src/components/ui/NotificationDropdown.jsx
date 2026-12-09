import React, { useEffect, useState } from 'react';
import { Button, EmptyState, Icon } from './index.jsx';

export default function NotificationDropdown({ api }) {
    const [open, setOpen] = useState(false);
    const [items, setItems] = useState([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (!open) return;
        let current = true;
        setLoading(true);
        api.request('/api/v1/notifications?per_page=6')
            .then((response) => {
                if (current) {
                    setItems(response.data?.data ?? []);
                    setUnreadCount(response.unread_count ?? 0);
                }
            })
            .catch(() => { if (current) setItems([]); })
            .finally(() => { if (current) setLoading(false); });

        return () => { current = false; };
    }, [api, open]);

    async function markRead(id) {
        await api.request(`/api/v1/notifications/${id}/read`, { method: 'PATCH' });
        setItems((current) => current.map((item) => item.id === id ? { ...item, read_at: new Date().toISOString() } : item));
        setUnreadCount((count) => Math.max(0, count - 1));
    }

    async function markAllRead() {
        await api.request('/api/v1/notifications/read-all', { method: 'PATCH' });
        setItems((current) => current.map((item) => ({ ...item, read_at: new Date().toISOString() })));
        setUnreadCount(0);
    }

    return <div className="relative">
        <Button variant="secondary" size="icon" aria-label={`Notifications${unreadCount ? `, ${unreadCount} unread` : ''}`} aria-expanded={open} onClick={() => setOpen((value) => !value)} className="relative border-slate-200 bg-white">
            <Icon name="bell" size={18} />
            {unreadCount > 0 && <span className="absolute -right-1 -top-1 grid min-h-5 min-w-5 place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white">{unreadCount > 9 ? '9+' : unreadCount}</span>}
        </Button>
        {open && <section aria-label="Notifications" className="absolute right-0 top-12 z-50 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
            <header className="flex items-center justify-between border-b border-slate-100 px-4 py-3"><div><h2 className="text-sm font-semibold">Notifications</h2><p className="text-xs text-slate-500">{unreadCount} unread</p></div>{unreadCount > 0 && <button onClick={markAllRead} className="inline-flex min-h-9 items-center rounded-lg px-2.5 text-xs font-semibold text-indigo-700 hover:bg-blue-50">Mark all read</button>}</header>
            {loading ? <p className="px-4 py-7 text-center text-sm text-slate-500">Loading notifications...</p> : items.length === 0 ? <EmptyState title="You're all caught up" description="New ERP updates will appear here." /> : <ul className="max-h-96 divide-y divide-slate-100 overflow-y-auto">{items.map((item) => <li key={item.id} className="flex items-start gap-3 px-4 py-3"><span className={`mt-1 size-2 shrink-0 rounded-full ${item.read_at ? 'bg-slate-300' : 'bg-indigo-600'}`} /><div className="min-w-0 flex-1"><p className="text-sm text-slate-700">{item.data?.message ?? item.data?.title ?? item.type.split('\\').pop()}</p><p className="mt-1 text-xs text-slate-400">{new Date(item.created_at).toLocaleString()}</p></div>{!item.read_at && <button aria-label="Mark notification as read" onClick={() => markRead(item.id)} className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"><Icon name="check" size={16} /></button>}</li>)}</ul>}
        </section>}
    </div>;
}
