import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Alert, Box, Button, TextField, Typography } from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import {
    validateEmail, validateUsername, validateNewPassword, validateRequired
} from '../utils/validation';

export default function Register() {
    const { register } = useData();
    const { notify } = useNotifications();
    const navigate = useNavigate();

    const [form, setForm] = useState({
        username: '', name: '', email: '', password: '', confirmPassword: ''
    });
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const setField = (key, value) => setForm((prev) => ({ ...prev, [key]: value }));

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        if (!validateUsername(form.username)) {
            setError('Username must be 3–50 characters: letters, numbers, dot, dash or underscore.');
            return;
        }
        if (!validateRequired(form.name, 100)) {
            setError('Enter your full name.');
            return;
        }
        if (!validateEmail(form.email)) {
            setError('Enter a valid email address.');
            return;
        }
        if (!validateNewPassword(form.password)) {
            setError('Password must be at least 8 characters with a letter and a number.');
            return;
        }
        if (form.password !== form.confirmPassword) {
            setError('Passwords do not match.');
            return;
        }
        setBusy(true);
        const result = await register(form);
        setBusy(false);
        if (!result.success) {
            setError(result.error || 'Registration failed.');
            return;
        }
        notify('Welcome to RwandaFlix! Your account is ready.');
        navigate('/', { replace: true });
    };

    return (
        <Box sx={styles.page}>
            <Box component="form" onSubmit={handleSubmit} sx={styles.card}>
                <Typography variant="h4" component="h1" fontWeight={800} gutterBottom>
                    Create your account
                </Typography>
                <Typography sx={{ color: 'var(--muted)', mb: 2 }}>
                    Register with a username, email, and confirmed password. Passwords are hashed on the server.
                </Typography>
                <TextField label="Username" required fullWidth value={form.username}
                    onChange={(e) => setField('username', e.target.value)} autoComplete="username" />
                <TextField label="Full name" required fullWidth value={form.name}
                    onChange={(e) => setField('name', e.target.value)} autoComplete="name" />
                <TextField label="Email" type="email" required fullWidth value={form.email}
                    onChange={(e) => setField('email', e.target.value)} autoComplete="email" />
                <TextField label="Password" type="password" required fullWidth value={form.password}
                    onChange={(e) => setField('password', e.target.value)} autoComplete="new-password"
                    helperText="Minimum 8 characters, including a letter and a number." />
                <TextField label="Confirm password" type="password" required fullWidth
                    value={form.confirmPassword}
                    onChange={(e) => setField('confirmPassword', e.target.value)}
                    autoComplete="new-password" />
                {error && <Alert severity="error">{error}</Alert>}
                <Button type="submit" variant="contained" size="large" disabled={busy}>
                    {busy ? 'Creating account...' : 'Register'}
                </Button>
                <Typography variant="body2">
                    Already registered? <Link to="/login">Sign in</Link>
                </Typography>
            </Box>
        </Box>
    );
}

const styles = {
    page: { display: 'flex', justifyContent: 'center', p: '40px 20px' },
    card: {
        width: '100%', maxWidth: 520, display: 'flex', flexDirection: 'column', gap: 2,
        p: 4, borderRadius: 4, background: 'var(--surface)',
        border: '1px solid var(--border)', boxShadow: 'var(--shadow)'
    }
};
