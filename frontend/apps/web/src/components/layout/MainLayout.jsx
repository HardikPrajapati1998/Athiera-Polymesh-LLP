import React, { useEffect, useMemo, useRef, useState } from 'react';
import { branding as defaultBranding } from '../../theme/branding-config.js';
import NotificationDropdown from '../ui/NotificationDropdown.jsx';
import { Breadcrumbs, Button, Icon } from '../ui/index.jsx';
import SidebarNav from './SidebarNav.jsx';

export default function MainLayout({ account, active, navigationGroups, api, mode, brand, onToggleTheme, onSignOut, onNavigate, children }) {
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [profileOpen, setProfileOpen] = useState(false);
    const searchRef = useRef(null);

    useEffect(() => {
        const onKey = (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                searchRef.current?.focus();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);
    const [collapsedPreference, setCollapsedPreference] = useState(() => window.localStorage.getItem('athiera.sidebar.collapsed') === '1');
    const [isDesktop, setIsDesktop] = useState(() => window.matchMedia('(min-width: 1024px)').matches);
    const collapsed = collapsedPreference && isDesktop;

    useEffect(() => {
        const query = window.matchMedia('(min-width: 1024px)');
        const onChange = (event) => setIsDesktop(event.matches);
        query.addEventListener('change', onChange);
        return () => query.removeEventListener('change', onChange);
    }, []);

    function toggleCollapsed() {
        setCollapsedPreference((value) => {
            window.localStorage.setItem('athiera.sidebar.collapsed', value ? '0' : '1');
            return !value;
        });
    }

    const filteredGroups = useMemo(() => navigationGroups
        .map((group) => ({ ...group, items: group.items.filter((item) => `${item.title} ${item.label}`.toLowerCase().includes(search.toLowerCase())) }))
        .filter((group) => group.items.length > 0), [navigationGroups, search]);
    const filteredNavigation = useMemo(() => filteredGroups.flatMap((group) => group.items), [filteredGroups]);
    const initials = account.data.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();

    function navigate(label) {
        onNavigate(label);
        setMobileMenuOpen(false);
        setSearch('');
    }

    return <div className="min-h-screen lg:flex">
        {mobileMenuOpen && <button aria-label="Close navigation" className="fixed inset-0 z-30 bg-slate-950/50 backdrop-blur-[2px] lg:hidden" onClick={() => setMobileMenuOpen(false)} />}
        <aside className={`erp-sidebar fixed inset-y-0 left-0 z-40 flex w-[17rem] flex-col transition-[transform,width] duration-200 lg:static lg:translate-x-0 ${collapsed ? 'lg:w-[4.75rem]' : ''} ${mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'}`}>
            <div className={`flex h-[5.25rem] items-center border-b border-white/10 ${collapsed ? 'justify-center px-2' : 'justify-between px-5'}`}>
                {collapsed
                    ? <img src={defaultBranding.logoIcon} alt={defaultBranding.companyName} className="h-10 w-auto" />
                    : <><img src={brand.logo ?? defaultBranding.logoLight} alt={defaultBranding.companyName} className="h-11 w-auto" /><span className="ml-auto mr-2 rounded-md bg-[var(--erp-primary)] px-1.5 py-0.5 text-[10px] font-bold text-white">ERP</span></>}
                <button aria-label="Close navigation" onClick={() => setMobileMenuOpen(false)} className="rounded-lg p-2 text-slate-300 hover:bg-white/10 lg:hidden"><Icon name="close" /></button>
            </div>
            {!collapsed && <p className="erp-sidebar-muted px-5 pb-2 pt-6 text-[10px] font-bold uppercase tracking-[.18em]">ERP Workspace</p>}
            {collapsed && <div className="h-6" />}
            <SidebarNav groups={filteredGroups} active={active} collapsed={collapsed} searching={Boolean(search)} onNavigate={navigate} />
            <button type="button" onClick={toggleCollapsed} aria-label={collapsedPreference ? 'Expand sidebar' : 'Collapse sidebar'} aria-pressed={collapsedPreference} className={`erp-sidebar-item erp-sidebar-muted group relative mx-3 mb-2 hidden min-h-10 items-center gap-3 rounded-xl text-sm font-medium transition lg:flex ${collapsed ? 'justify-center px-0' : 'px-3'}`}><Icon name="panelLeft" size={18} />{!collapsed && 'Collapse sidebar'}{collapsed && <span role="tooltip" className="pointer-events-none absolute left-full top-1/2 z-50 ml-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition-opacity group-hover:opacity-100">Expand sidebar</span>}</button>
            <div className={`m-3 flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[.04] ${collapsed ? 'justify-center p-2' : 'p-4'}`}><span className="grid size-10 shrink-0 place-items-center rounded-xl bg-white/10 text-white"><Icon name="bank" size={20} /></span>{!collapsed && <div><p className="text-sm font-semibold text-white">Athiera ERP</p><p className="text-xs text-slate-400">v1.0.0</p></div>}</div>
        </aside>
        <div className="min-w-0 flex-1">
            <header className="erp-header sticky top-0 z-20 flex min-h-[5.25rem] items-center justify-between gap-3 border-b border-slate-200 px-4 sm:px-7">
                <div className="flex min-w-0 items-center gap-3">
                    <Button variant="secondary" size="icon" aria-label="Open navigation" onClick={() => setMobileMenuOpen(true)} className="border-slate-200 bg-white lg:hidden"><Icon name="menu" /></Button>
                    <div className="min-w-0"><div className="hidden sm:block"><Breadcrumbs items={[{ label: 'Workspace', onClick: () => navigate('Overview') }, { label: navigationGroups.flatMap((group) => group.items).find((item) => item.label === active)?.title ?? active }]} /></div>{active === 'Overview' ? <><h1 className="truncate text-base font-bold text-slate-900 sm:text-lg">{`Good ${new Date().getHours() < 12 ? 'morning' : new Date().getHours() < 17 ? 'afternoon' : 'evening'}, ${account.data.name.split(' ')[0]}`} <span aria-hidden="true">👋</span></h1><p className="hidden truncate text-xs text-slate-500 sm:block">Here’s what’s happening in your ERP today.</p></> : <h1 className="truncate text-sm font-semibold text-slate-900 sm:hidden">{active}</h1>}</div>
                </div>
                <div className="flex items-center gap-2 sm:gap-3">
                    <div className="relative hidden lg:block"><Icon name="search" size={17} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/><input ref={searchRef} aria-label="Find a workspace section" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search anything…" className="h-10 w-56 rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-14 xl:w-64 text-sm text-slate-700 outline-none focus:border-indigo-500 focus:bg-white" />{!search && <kbd className="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 rounded-md border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-400">Ctrl K</kbd>}{search && <div className="absolute left-0 right-0 top-12 z-30 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-lg">{filteredNavigation.map((item) => <button key={item.label} onClick={() => navigate(item.label)} className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-50"><Icon name={item.icon} size={16}/>{item.label}</button>)}</div>}</div>
                    <NotificationDropdown api={api} />
                    <Button variant="secondary" size="icon" aria-label={`Switch to ${mode === 'dark' ? 'light' : 'dark'} theme`} title={`Switch to ${mode === 'dark' ? 'light' : 'dark'} theme`} onClick={onToggleTheme} className="border-slate-200 bg-white"><Icon name={mode === 'dark' ? 'sun' : 'moon'} size={18}/></Button>
                    <div className="relative"><button onClick={() => setProfileOpen((value) => !value)} aria-expanded={profileOpen} aria-label="Open profile menu" className="flex items-center gap-2 rounded-xl p-1.5 text-left hover:bg-slate-100"><span className="grid size-9 place-items-center rounded-full bg-indigo-100 text-xs font-bold text-indigo-800">{initials}</span><span className="hidden max-w-36 sm:block"><span className="block truncate text-sm font-semibold text-slate-800">{account.data.name}</span><span className="block text-xs text-slate-500">ERP account</span></span><Icon name="chevron" size={15} className="hidden text-slate-400 sm:block"/></button>{profileOpen && <div className="absolute right-0 top-12 z-40 w-52 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg"><div className="border-b border-slate-100 px-3 py-2 sm:hidden"><p className="truncate text-sm font-semibold">{account.data.name}</p><p className="truncate text-xs text-slate-500">{account.data.email}</p></div><button onClick={onSignOut} className="flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-left text-sm text-slate-700 hover:bg-slate-50"><Icon name="logout" size={16}/>Sign out</button></div>}</div>
                </div>
            </header>
            <main id="main-content" className="mx-auto w-full min-w-0 max-w-[1440px] space-y-7 px-4 py-7 sm:px-7 lg:px-9">{children}</main>
            <footer className="px-4 pb-6 text-center text-xs text-slate-400 sm:px-7">Athiera ERP <span className="px-1">·</span> Athiera Polymesh LLP</footer>
        </div>
    </div>;
}
