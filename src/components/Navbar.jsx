
import { useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import {
    Drawer,
    IconButton,
    List,
    ListItemButton,
    ListItemText,
    Divider
} from '@mui/material';

import { useData } from '../context/DataContent';
import { useTheme } from '../theme/Theme';
import '../assets/styles/components/_navbar.scss';

export default function Navbar() {
    const { currentUser, isLoggedIn, logout, isAdmin } = useData();
    const { colorScheme, toggleColorScheme } = useTheme();

    const [drawerOpen, setDrawerOpen] = useState(false);
    const [loggingOut, setLoggingOut] = useState(false);
    const [logoutError, setLogoutError] = useState('');

    const links = [
        { label: 'Home', path: '/' },
        { label: 'Movies', path: '/movies' },
        { label: 'Genres', path: '/genres' },
        { label: 'Actors', path: '/actors' },
        ...(isLoggedIn
            ? [
                { label: 'Watchlist', path: '/watchlist' },
                { label: 'For You', path: '/recommendations' },
                { label: 'Plans', path: '/subscription' },
                { label: 'My Plan', path: '/my-subscription' },
                { label: 'Billing', path: '/billing' },
                { label: 'Profile', path: '/profile' }
            ]
            : []),
        ...(isAdmin
            ? [
                { label: 'Dashboard', path: '/dashboard' },
                { label: 'Admin', path: '/admin' },
                { label: 'Users', path: '/admin/users' },
                { label: 'Reports', path: '/reports' }
            ]
            : [])
    ];

    const closeDrawer = () => setDrawerOpen(false);

    const handleLogout = async () => {
        if (loggingOut) return;

        setLoggingOut(true);
        setLogoutError('');

        try {
            const result = await logout();

            if (!result.success) {
                setLogoutError(
                    result.error || 'Logout failed. Please try again.'
                );
                return;
            }

            closeDrawer();
        } catch (error) {
            console.error('RwandaFlix logout error:', error);
            setLogoutError('Unable to log out. Please try again.');
        } finally {
            setLoggingOut(false);
        }
    };

    const logoutErrorMessage = logoutError ? (
        <span
            role="alert"
            style={{
                color: '#e5484d',
                fontSize: '12px',
                lineHeight: 1.4
            }}
        >
            {logoutError}
        </span>
    ) : null;

    return (
        <>
            <nav className="rf-navbar">
                <div className="rf-navbar-inner">

                    <div className="rf-navbar-brand-area">
                        <IconButton
                            className="rf-menu-button"
                            onClick={() => setDrawerOpen(true)}
                            aria-label="Open navigation menu"
                            aria-expanded={drawerOpen}
                            sx={{ color: 'var(--text)' }}
                        >
                            ☰
                        </IconButton>

                        <Link to="/" className="rf-brand">
                            <img
                                src="/RwandaFlix/posters/logo.png"
                                alt="RwandaFlix logo"
                                className="rf-brand-logo"
                            />

                            <span className="rf-brand-text">
                                <strong>
                                    RWANDA<span>FLIX</span>
                                </strong>
                                <small>CINEMA WITHOUT BORDERS</small>
                            </span>
                        </Link>
                    </div>

                    <div className="rf-nav-links">
                        {links.map((item) => (
                            <NavLink
                                key={item.path}
                                to={item.path}
                                end={item.path === '/'}
                                className={({ isActive }) =>
                                    `rf-nav-link${isActive ? ' active' : ''}`
                                }
                            >
                                {item.label}
                            </NavLink>
                        ))}
                    </div>

                    <div className="rf-nav-actions">
                        {logoutErrorMessage}

                        <span className="rf-nav-user">
                            {isLoggedIn
                                ? currentUser?.name
                                : 'Guest'}
                        </span>

                        {isLoggedIn ? (
                            <button
                                type="button"
                                className="rf-nav-auth"
                                onClick={handleLogout}
                                disabled={loggingOut}
                            >
                                {loggingOut
                                    ? 'Logging out...'
                                    : 'Logout'}
                            </button>
                        ) : (
                            <>
                                <Link to="/login" className="rf-nav-auth">Login</Link>
                                <Link to="/register" className="rf-nav-auth">Register</Link>
                            </>
                        )}

                        <button
                            type="button"
                            className="rf-theme-toggle"
                            onClick={toggleColorScheme}
                            aria-label="Toggle color theme"
                        >
                            {colorScheme === 'dark'
                                ? '☀ Light'
                                : '☾ Dark'}
                        </button>
                    </div>
                </div>
            </nav>

            <Drawer
                anchor="left"
                open={drawerOpen}
                onClose={closeDrawer}
                PaperProps={{
                    sx: {
                        backgroundColor: 'var(--surface)',
                        color: 'var(--text)',
                        width: 280
                    }
                }}
            >
                <div className="rf-drawer">
                    <div className="rf-drawer-title">
                        RWANDA<span>FLIX</span>
                    </div>

                    <Divider sx={{ borderColor: 'var(--border)' }} />

                    <List>
                        {links.map((item) => (
                            <ListItemButton
                                key={item.path}
                                component={NavLink}
                                to={item.path}
                                onClick={closeDrawer}
                            >
                                <ListItemText primary={item.label} />
                            </ListItemButton>
                        ))}
                    </List>

                    <Divider sx={{ borderColor: 'var(--border)' }} />

                    <div className="rf-drawer-actions">
                        {logoutError && (
                            <div
                                role="alert"
                                style={{
                                    color: '#e5484d',
                                    fontSize: '13px'
                                }}
                            >
                                {logoutError}
                            </div>
                        )}

                        {isLoggedIn ? (
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={loggingOut}
                            >
                                {loggingOut
                                    ? 'Logging out...'
                                    : 'Logout'}
                            </button>
                        ) : (
                            <>
                                <Link to="/login" onClick={closeDrawer}>Login</Link>
                                <Link to="/register" onClick={closeDrawer}>Register</Link>
                            </>
                        )}

                        <button
                            type="button"
                            onClick={toggleColorScheme}
                        >
                            {colorScheme === 'dark'
                                ? 'Switch to Light Mode'
                                : 'Switch to Dark Mode'}
                        </button>
                    </div>
                </div>
            </Drawer>
        </>
    );
}
