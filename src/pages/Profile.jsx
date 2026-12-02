import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Avatar, Box, Button, Chip, CircularProgress, Dialog, DialogActions,
    DialogContent, DialogTitle, Divider, List, ListItem, ListItemAvatar,
    ListItemText, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import {
    validateEmail, validateUsername, validateRequired, validateNewPassword, validateFile
} from '../utils/validation';
import '../assets/styles/components/_card.scss';

export default function Profile() {
    const {
        refreshSession, listGenres, getProfile, updateProfile, uploadPhoto,
        changePassword, subscriptions, viewingHistory
    } = useData();
    const { notify } = useNotifications();

    const [profile, setProfile] = useState(null);
    const [counts, setCounts] = useState({});
    const [genres, setGenres] = useState([]);
    const [plan, setPlan] = useState(null);
    const [loading, setLoading] = useState(true);
    const [form, setForm] = useState({});
    const [passwordForm, setPasswordForm] = useState({
        currentPassword: '', newPassword: '', confirmPassword: ''
    });
    const [target, setTarget] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [watching, setWatching] = useState([]);
    const [activityError, setActivityError] = useState('');

    const load = async () => {
        const [profileResult, planResult, genresResult, activityResult] = await Promise.all([
            getProfile(), subscriptions(), listGenres(), viewingHistory()
        ]);
        if (profileResult.user) {
            setProfile(profileResult.user);
            setCounts(profileResult.counts || {});
            setForm({
                name: profileResult.user.name || '',
                username: profileResult.user.username || '',
                email: profileResult.user.email || '',
                phone: profileResult.user.phone || '',
                bio: profileResult.user.bio || '',
                dateOfBirth: profileResult.user.dateOfBirth || '',
                favouriteGenres: profileResult.user.favouriteGenres || []
            });
        } else setError(profileResult.error || 'Unable to load profile');
        if (planResult.current) setPlan(planResult.current);
        if (genresResult.success) setGenres(genresResult.genres || []);
        else setError(genresResult.error || 'Unable to load favourite genre options.');
        if (activityResult.success) {
            setWatching(activityResult.activity || []);
            setActivityError('');
        } else {
            setActivityError(activityResult.error || 'Unable to load viewing activity.');
        }
        setLoading(false);
    };

    useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

    const setField = (key, value) => setForm((prev) => ({ ...prev, [key]: value }));

    const saveProfile = async (event) => {
        event.preventDefault();
        setError('');
        if (!validateRequired(form.name, 100) || !validateUsername(form.username)
            || !validateEmail(form.email)) {
            setError('Check your name, username and email address.');
            return;
        }
        if (form.bio && !validateRequired(form.bio, 1000)) {
            setError('Biography is too long.');
            return;
        }
        setBusy(true);
        const result = await updateProfile(form);
        setBusy(false);
        if (!result.success) {
            setError(result.error);
            return;
        }
        notify('Profile saved');
        await refreshSession();
        load();
    };

    const upload = async (event) => {
        const file = event.target.files?.[0];
        if (!file) return;
        if (!validateFile(file)) {
            notify('Photo must be a JPG, PNG or WebP image under 5 MB', 'error');
            return;
        }
        setBusy(true);
        const result = await uploadPhoto(file);
        setBusy(false);
        notify(result.success ? 'Profile photo updated' : result.error, result.success ? 'success' : 'error');
        if (result.success) load();
    };

    const savePassword = async () => {
        setError('');
        if (!validateNewPassword(passwordForm.newPassword)) {
            setError('New password must be 8+ characters with a letter and a number.');
            return;
        }
        if (passwordForm.newPassword !== passwordForm.confirmPassword) {
            setError('New passwords do not match.');
            return;
        }
        setBusy(true);
        const result = await changePassword(passwordForm);
        setBusy(false);
        if (!result.success) {
            setError(result.error);
            return;
        }
        setPasswordForm({ currentPassword: '', newPassword: '', confirmPassword: '' });
        setTarget(null);
        notify('Password changed');
    };

    if (loading) {
        return <Box sx={{ p: 6, textAlign: 'center' }}><CircularProgress /><Typography mt={2}>Loading profile...</Typography></Box>;
    }

    const toggleGenre = (name) => setField('favouriteGenres', (
        (form.favouriteGenres || []).includes(name)
            ? form.favouriteGenres.filter((item) => item !== name)
            : [...(form.favouriteGenres || []), name]
    ));

    return (
        <Box sx={{ p: 3 }}>
            {error && <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError('')}>{error}</Alert>}

            <Box sx={styles.summary}>
                <Avatar src={profile?.photoUrl || undefined} alt={profile?.name}
                    sx={{ width: 96, height: 96, fontSize: 40, bgcolor: '#d6a64c', color: '#111' }}>
                    {profile?.name?.charAt(0) || '?'}
                </Avatar>
                <Box flex={1} minWidth={0}>
                    <Typography variant="h4" component="h1" fontWeight={800}>{profile?.name}</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        @{profile?.username} • {profile?.email} • {profile?.role}
                    </Typography>
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 1.5 }}>
                        <Chip size="small" label={`${counts.watchlist_count ?? 0} watchlist`} />
                        <Chip size="small" label={`${counts.views_count ?? 0} views`} />
                        <Chip size="small" label={`${counts.transactions_count ?? 0} transactions`} />
                        <Chip size="small" color={plan?.status === 'active' ? 'success' : 'default'}
                            label={plan ? `${plan.planName} (${plan.status})` : 'No plan'} />
                    </Box>
                </Box>
                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                    <Button variant="outlined" component="label" disabled={busy}>
                        {busy ? 'Uploading...' : 'Change photo'}
                        <input hidden accept="image/jpeg,image/png,image/webp" type="file" onChange={upload} />
                    </Button>
                    <Button variant="outlined" onClick={() => { setError(''); setTarget('password'); }}>
                        Change password
                    </Button>
                </Box>
            </Box>

            <Box component="form" onSubmit={saveProfile} sx={styles.card}>
                <Typography variant="h6" gutterBottom>Edit profile</Typography>
                <Box sx={styles.grid}>
                    <TextField label="Full name" required value={form.name || ''}
                        onChange={(e) => setField('name', e.target.value)} inputProps={{ maxLength: 100 }} />
                    <TextField label="Username" required value={form.username || ''}
                        onChange={(e) => setField('username', e.target.value)} inputProps={{ maxLength: 50 }} />
                    <TextField label="Email" type="email" required value={form.email || ''}
                        onChange={(e) => setField('email', e.target.value)} />
                    <TextField label="Phone" value={form.phone || ''}
                        onChange={(e) => setField('phone', e.target.value)} inputProps={{ maxLength: 30 }} />
                    <TextField label="Date of birth" type="date" value={form.dateOfBirth || ''}
                        InputLabelProps={{ shrink: true }} onChange={(e) => setField('dateOfBirth', e.target.value)} />
                </Box>
                <TextField label="Biography" fullWidth multiline minRows={3} value={form.bio || ''}
                    onChange={(e) => setField('bio', e.target.value)} inputProps={{ maxLength: 1000 }} />
                <Divider sx={{ my: 1, borderColor: 'var(--border)' }} />
                <Typography variant="subtitle2" gutterBottom>Favourite genres (used by recommendations)</Typography>
                <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                    {genres.map((genre) => (
                        <Chip key={genre.id} label={genre.name} clickable size="small"
                            color={(form.favouriteGenres || []).includes(genre.name) ? 'primary' : 'default'}
                            onClick={() => toggleGenre(genre.name)} />
                    ))}
                </Box>
                <Box>
                    <Button type="submit" variant="contained" disabled={busy}>
                        {busy ? 'Saving...' : 'Save profile'}
                    </Button>
                </Box>
            </Box>

            <Box sx={styles.card}>
                <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 1 }}>
                    <div>
                        <Typography variant="h6">Your watchlist</Typography>
                        <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                            Saved titles are stored in MySQL, not in your browser.
                        </Typography>
                    </div>
                    <Button component={Link} to="/watchlist" variant="outlined">Open watchlist</Button>
                </Box>
            </Box>

            <Box sx={styles.card}>
                <Typography variant="h6">Recent viewing activity</Typography>
                <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                    Playback is simulated; these entries come from your account’s viewing history.
                </Typography>
                {activityError && <Alert severity="error">{activityError}</Alert>}
                {!activityError && watching.length === 0 && (
                    <Alert severity="info">No viewing activity has been recorded yet.</Alert>
                )}
                {watching.length > 0 && (
                    <List disablePadding>
                        {watching.map((item) => (
                            <ListItem key={item.id} divider>
                                <ListItemAvatar>
                                    <Avatar variant="rounded" src={item.poster || undefined} alt="" />
                                </ListItemAvatar>
                                <ListItemText
                                    primary={item.title}
                                    secondary={`${item.genre} · ${new Date(item.viewedAt).toLocaleString()} · ${Math.round((item.simulatedDurationSeconds || 0) / 60)} simulated min`}
                                />
                            </ListItem>
                        ))}
                    </List>
                )}
            </Box>

            <Dialog open={target === 'password'} onClose={() => setTarget(null)} fullWidth maxWidth="sm">
                <DialogTitle>Change password</DialogTitle>
                <DialogContent sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: '16px !important' }}>
                    {error && <Alert severity="error">{error}</Alert>}
                    <TextField label="Current password" type="password" fullWidth
                        value={passwordForm.currentPassword}
                        onChange={(e) => setPasswordForm({ ...passwordForm, currentPassword: e.target.value })} />
                    <TextField label="New password" type="password" fullWidth
                        value={passwordForm.newPassword}
                        helperText="At least 8 characters with a letter and a number"
                        onChange={(e) => setPasswordForm({ ...passwordForm, newPassword: e.target.value })} />
                    <TextField label="Confirm new password" type="password" fullWidth
                        value={passwordForm.confirmPassword}
                        onChange={(e) => setPasswordForm({ ...passwordForm, confirmPassword: e.target.value })} />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setTarget(null)}>Cancel</Button>
                    <Button variant="contained" onClick={savePassword} disabled={busy}>Change password</Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

const styles = {
    summary: {
        display: 'flex', gap: 3, alignItems: 'center', flexWrap: 'wrap', mb: 3, p: 3,
        background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '20px', boxShadow: 'var(--shadow)'
    },
    card: {
        display: 'flex', flexDirection: 'column', gap: 2, mb: 3, p: 3,
        background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '20px', boxShadow: 'var(--shadow)'
    },
    grid: {
        display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 220px), 1fr))', gap: 2
    }
};
