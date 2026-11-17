import { useEffect, useMemo, useState } from 'react';
import { Alert, Box, Button, CircularProgress } from '@mui/material';
import {
    BarChart, Bar, XAxis, YAxis, Tooltip,
    ResponsiveContainer, CartesianGrid
} from 'recharts';
import { Link } from 'react-router-dom';
import { useData } from '../context/DataContent';
import './Dashboard.scss';

export default function Dashboard() {
    const { movies, moviesLoading, currentUser, isLoggedIn, isAdmin } = useData();
    const [stats, setStats] = useState(null);
    const [error, setError] = useState('');
    const [statsLoading, setStatsLoading] = useState(true);

    useEffect(() => {
        if (!isAdmin) {
            setStatsLoading(false);
            return;
        }
        let cancelled = false;
        async function loadStats() {
            setStatsLoading(true);
            try {
                const response = await fetch('/RwandaFlix/api/admin_stats.php', {
                    credentials: 'same-origin', cache: 'no-store'
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.error || 'Could not load statistics');
                if (!cancelled) { setStats(data.stats); setError(''); }
            } catch (err) {
                if (!cancelled) setError(err.message || 'Dashboard unavailable');
            } finally {
                if (!cancelled) setStatsLoading(false);
            }
        }
        loadStats();
        return () => { cancelled = true; };
    }, [isAdmin]);

    // Hooks must run on EVERY render (including when logged out).
    const chartData = useMemo(() => movies.slice(0, 18).map((movie) => ({
        name: movie.title.length > 16 ? `${movie.title.slice(0, 16)}…` : movie.title,
        rating: Number(movie.rating)
    })), [movies]);

    if (!isLoggedIn || !isAdmin) {
        return (
            <div className="dashboard-page">
                <div className="dashboard-card">
                    <h1>Administrator access required</h1>
                    <p>This dashboard is only available to RwandaFlix administrators.</p>
                    <Link to="/login" className="dashboard-login-link">Go to Login</Link>
                </div>
            </div>
        );
    }

    return (
        <div className="dashboard-page">
            <header className="dashboard-header">
                <div>
                    <h1>Dashboard</h1>
                    <p>Real movie and user statistics from the RwandaFlix database.</p>
                </div>
                <div className="dashboard-badge">Admin: {currentUser?.name}</div>
            </header>
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {statsLoading && <Box display="flex" gap={2} alignItems="center" mb={3}>
                <CircularProgress size={20} /> Loading database statistics...
            </Box>}
            <div className="dashboard-stats">
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Total Movies</span>
                    <strong>{stats?.totalMovies ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Average Rating</span>
                    <strong>{stats ? Number(stats.averageRating).toFixed(1) : '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Registered Users</span>
                    <strong>{stats?.totalUsers ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Featured Movies</span>
                    <strong>{stats?.featuredMovies ?? '—'}</strong>
                </div>
            </div>
            <section className="dashboard-chart-section">
                <div className="dashboard-chart-heading">
                    <h2>Movie Ratings</h2>
                    <p>Ratings for the latest 18 movies uploaded to MariaDB.</p>
                </div>
                {moviesLoading ? (
                    <p>Loading movies...</p>
                ) : chartData.length === 0 ? (
                    <p>No movies uploaded yet. Use the <Link to="/admin">Admin Panel</Link> to add one.</p>
                ) : (
                    <ResponsiveContainer width="100%" height={340}>
                        <BarChart data={chartData}>
                            <CartesianGrid strokeDasharray="3 3" stroke="#374151" />
                            <XAxis dataKey="name" stroke="#cbd5e1" />
                            <YAxis stroke="#cbd5e1" domain={[0, 10]} />
                            <Tooltip contentStyle={{
                                backgroundColor: '#1f2937', border: '1px solid #374151',
                                borderRadius: '10px', color: '#fff'
                            }} labelStyle={{ color: '#cbd5e1' }} />
                            <Bar dataKey="rating" fill="#84b9fa" radius={[8, 8, 0, 0]} />
                        </BarChart>
                    </ResponsiveContainer>
                )}
            </section>
            <Box mt={3}>
                <Button variant="contained" component={Link} to="/admin">
                    Manage Movies
                </Button>
            </Box>
        </div>
    );
}
