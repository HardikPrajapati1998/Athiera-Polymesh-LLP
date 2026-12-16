import React, { useEffect, useState } from 'react';
import { Icon } from '../ui/index.jsx';

function Tooltip({ children }) {
    return <span role="tooltip" className="pointer-events-none absolute left-full top-1/2 z-50 ml-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition-opacity group-focus-visible:opacity-100 group-hover:opacity-100">{children}</span>;
}

function SidebarItem({ item, active, collapsed, onNavigate }) {
    const isActive = active === item.label;
    return <li>
        <button type="button" aria-current={isActive ? 'page' : undefined} aria-label={collapsed ? item.title : undefined} onClick={() => onNavigate(item.label)} className={`erp-sidebar-item group relative flex min-h-10 w-full items-center gap-3 rounded-xl text-left text-sm font-medium transition ${collapsed ? 'justify-center px-0' : 'px-3'} ${isActive ? 'text-white' : 'erp-sidebar-muted'}`}>
            <Icon name={item.icon} size={18} />
            {!collapsed && <span className="truncate">{item.title}</span>}
            {!collapsed && isActive && <span className="ml-auto size-1.5 rounded-full bg-cyan-300" />}
            {collapsed && <Tooltip>{item.title}</Tooltip>}
        </button>
    </li>;
}

function SidebarGroup({ group, active, collapsed, forceOpen, open, onToggle, onNavigate }) {
    const containsActive = group.items.some((item) => item.label === active);

    if (collapsed) {
        return <div className="space-y-1 border-t border-white/10 pt-3 first:border-t-0 first:pt-0">
            <ul className="space-y-1">{group.items.map((item) => <SidebarItem key={item.label} item={item} active={active} collapsed onNavigate={onNavigate} />)}</ul>
        </div>;
    }

    const expanded = open || forceOpen;
    const panelId = `sidebar-group-${group.key}`;
    return <div>
        <button type="button" aria-expanded={expanded} aria-controls={panelId} onClick={onToggle} className={`erp-sidebar-item flex min-h-11 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-semibold transition ${containsActive ? 'text-white' : 'erp-sidebar-muted'}`}>
            <Icon name={group.icon} size={18} />
            <span className="flex-1 truncate">{group.title}</span>
            <Icon name="chevronDown" size={16} className={`transition-transform duration-300 ${expanded ? 'rotate-180' : ''}`} />
        </button>
        <div id={panelId} className={`grid transition-[grid-template-rows] duration-300 ease-in-out ${expanded ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`}>
            <div className="overflow-hidden">
                <ul inert={!expanded} className="ml-5 mt-1 space-y-0.5 border-l border-white/10 pl-3">
                    {group.items.map((item) => <SidebarItem key={item.label} item={item} active={active} onNavigate={onNavigate} />)}
                </ul>
            </div>
        </div>
    </div>;
}

export default function SidebarNav({ groups, active, collapsed = false, searching = false, onNavigate }) {
    const activeGroupKey = groups.find((group) => group.items.some((item) => item.label === active))?.key ?? null;
    const [openKey, setOpenKey] = useState(activeGroupKey);

    useEffect(() => { if (activeGroupKey) setOpenKey(activeGroupKey); }, [activeGroupKey]);

    return <nav aria-label="Main navigation" className={`flex-1 space-y-2 px-3 py-2 ${collapsed ? 'overflow-visible' : 'overflow-y-auto'}`}>
        {groups.map((group) => <SidebarGroup key={group.key} group={group} active={active} collapsed={collapsed} forceOpen={searching} open={openKey === group.key} onToggle={() => setOpenKey((current) => current === group.key ? null : group.key)} onNavigate={onNavigate} />)}
        {groups.length === 0 && !collapsed && <p className="erp-sidebar-muted px-3 py-4 text-sm">No matching sections</p>}
    </nav>;
}
