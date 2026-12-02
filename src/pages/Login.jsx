
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, TextField, Typography } from '@mui/material';
import { useData } from '../context/DataContent';
import { validateEmail, validatePassword } from '../utils/validation';

export default function Login() {
    const { login } = useData();
    const navigate = useNavigate();

    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');

        if (!validateEmail(email)) {
            setError('Please enter a valid email address.');
            return;
        }

        if (!validatePassword(password)) {
            setError('Password must be at least 6 characters long.');
            return;
        }

        setLoading(true);

        try {
            const result = await login({ email, password });

            if (!result.success) {
                setError(result.error || 'Login failed.');
                return;
            }

            navigate(result.user?.role === 'admin' ? '/dashboard' : '/', { replace: true });
        } catch (error) {
            setError('Unable to log in. Please try again.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div style={styles.page}>
            <div style={styles.card}>
                <div style={styles.welcome}>
                    <Typography variant="h3" component="h1" style={styles.title}>
                        Sign in to RwandaFlix
                    </Typography>

                    <Typography style={styles.subtitle}>
                        Securely log in and access your movies, watchlist,
                        and dashboard.
                    </Typography>
                </div>

                <form style={styles.form} onSubmit={handleSubmit}>
                    <TextField
                        label="Email"
                        value={email}
                        onChange={(event) => setEmail(event.target.value)}
                        type="email"
                        required
                        fullWidth
                        margin="normal"
                        autoComplete="email"
                    />

                    <TextField
                        label="Password"
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                        type="password"
                        required
                        fullWidth
                        margin="normal"
                        autoComplete="current-password"
                    />

                    {error && (
                        <div role="alert" style={styles.error}>
                            {error}
                        </div>
                    )}

                    <Button
                        type="submit"
                        variant="contained"
                        size="large"
                        fullWidth
                        disabled={loading}
                    >
                        {loading ? 'Signing in...' : 'Login'}
                    </Button>

                    <Typography style={styles.helpText}>
                        Enter the credentials of your registered RwandaFlix account.
                    </Typography>

                    <Typography style={styles.helpText}>
                        New here? <Link to="/register">Create an account</Link>
                    </Typography>
                </form>
            </div>
        </div>
    );
}

const styles = {
    page: {
        padding: '40px 24px',
        minHeight: 'calc(100vh - 96px)',
        display: 'flex',
        justifyContent: 'center',
        alignItems: 'center'
    },
    card: {
        width: '100%',
        maxWidth: '780px',
        backgroundColor: 'var(--surface)',
        borderRadius: '24px',
        boxShadow: 'var(--shadow)',
        border: '1px solid var(--border)',
        display: 'grid',
        gridTemplateColumns: '1.1fr 1fr',
        overflow: 'hidden'
    },
    welcome: {
        padding: '40px',
        borderRight: '1px solid var(--border)',
        display: 'flex',
        flexDirection: 'column',
        gap: '24px'
    },
    title: {
        marginBottom: '12px'
    },
    subtitle: {
        color: 'var(--muted)',
        lineHeight: 1.8
    },
    form: {
        padding: '40px',
        display: 'flex',
        flexDirection: 'column',
        gap: '20px'
    },
    error: {
        color: '#e5484d',
        fontSize: '14px'
    },
    helpText: {
        color: 'var(--muted)',
        fontSize: '14px',
        marginTop: '8px'
    }
};
