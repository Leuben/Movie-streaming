import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Chip, MenuItem, Pagination, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';

export default function Users() {
    const { adminUsers, updateUser, currentUser, isAdmin, isLoggedIn } = useData();
    const { notify } = useNotifications();

    const [users, setUsers] = useState([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const [busyId, setBusyId] = useState(0);
    const [query, setQuery] = useState('');

    const load = async () => {
        const result = await adminUsers();
        if (result.users) setUsers(result.users);
        else setError(result.error || 'Unable to load users');
        setLoading(false);
    };

    useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

    const change = async (user, field, value) => {
        setBusyId(user.id);
        setError('');
        const result = await updateUser({ id: user.id, [field]: value });
        setBusyId(0);
        if (!result.success) {
            setError(result.error);
            return;
        }
        notify('User account updated');
        load();
    };

    if (!isLoggedIn) {
        return <Alert severity="warning" sx={{ m: 3 }}>Please <Link to="/login">sign in</Link>.</Alert>;
    }
    if (!isAdmin) {
        return <Alert severity="error" sx={{ m: 3 }}>Administrator access required.</Alert>;
    }

    const filtered = users.filter((user) => (
        `${user.name} ${user.username} ${user.email}`.toLowerCase().includes(query.toLowerCase())
    ));

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ mb: 3 }}>
                <Typography variant="h4" component="h1" fontWeight={800}>User Management</Typography>
                <Typography sx={{ color: 'var(--muted)' }}>
                    Roles and account status are read from MySQL. You cannot modify your own administrator account here.
                </Typography>
            </Box>
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            <TextField label="Search users" fullWidth value={query} sx={{ mb: 3, maxWidth: 420 }}
                onChange={(e) => setQuery(e.target.value)} />

            {loading ? (
                <Typography>Loading users...</Typography>
            ) : (
                <Box sx={styles.table}>
                    <Box sx={styles.headerRow}>
                        <Typography>Name</Typography>
                        <Typography>Email</Typography>
                        <Typography>Role</Typography>
                        <Typography>Status</Typography>
                        <Typography>Activity</Typography>
                        <Typography>Joined</Typography>
                    </Box>
                    {filtered.map((user) => (
                        <Box key={user.id} sx={styles.row}>
                            <Box>
                                <Typography variant="body2" sx={{ fontWeight: 700 }}>{user.name}</Typography>
                                <Typography variant="caption" sx={{ color: 'var(--muted)' }}>@{user.username}</Typography>
                            </Box>
                            <Typography variant="body2">{user.email}</Typography>
                            <TextField select size="small" value={user.role}
                                disabled={busyId === user.id || user.id === currentUser?.id}
                                onChange={(e) => change(user, 'role', e.target.value)}>
                                <MenuItem value="user">user</MenuItem>
                                <MenuItem value="admin">admin</MenuItem>
                            </TextField>
                            <TextField select size="small" value={user.status}
                                disabled={busyId === user.id || user.id === currentUser?.id}
                                onChange={(e) => change(user, 'status', e.target.value)}>
                                <MenuItem value="active">active</MenuItem>
                                <MenuItem value="suspended">suspended</MenuItem>
                            </TextField>
                            <Box>
                                <Chip size="small" label={`${user.active_subscriptions} plan(s)`} />
                                <Typography variant="caption" sx={{ display: 'block', color: 'var(--muted)' }}>
                                    {user.views} views
                                </Typography>
                            </Box>
                            <Typography variant="body2">
                                {user.created_at ? new Date(user.created_at).toLocaleDateString() : '—'}
                            </Typography>
                        </Box>
                    ))}
                    {filtered.length === 0 && (
                        <Typography sx={{ p: 2 }}>No users match your search.</Typography>
                    )}
                </Box>
            )}
        </Box>
    );
}

const styles = {
    table: {
        background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '18px', overflowX: 'auto'
    },
    headerRow: {
        display: 'grid',
        gridTemplateColumns: 'repeat(6, minmax(140px, 1fr))',
        gap: 1, p: 2, borderBottom: '1px solid var(--border)', fontWeight: 700
    },
    row: {
        display: 'grid',
        gridTemplateColumns: 'repeat(6, minmax(140px, 1fr))',
        gap: 1, p: 2, alignItems: 'center', borderBottom: '1px solid var(--border)'
    }
};
