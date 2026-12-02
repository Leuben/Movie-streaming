import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Alert, Box, Button, CircularProgress, Typography } from '@mui/material';
import {
    Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Legend, Line,
    LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis
} from 'recharts';
import { useData } from '../context/DataContent';
import './Dashboard.scss';

const COLORS = ['#e50914', '#d6a64c', '#84b9fa', '#34d399', '#a78bfa', '#f472b6'];

export default function Dashboard() {
    const { analytics, currentUser, movies, moviesLoading } = useData();
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        let cancelled = false;
        analytics().then((result) => {
            if (cancelled) return;
            if (result.summary) setData(result);
            else setError(result.error || 'Analytics unavailable');
            setLoading(false);
        });
        return () => { cancelled = true; };
    }, [analytics]);

    const chartData = movies.slice(0, 12).map((movie) => ({
        name: movie.title.length > 14 ? `${movie.title.slice(0, 14)}…` : movie.title,
        rating: Number(movie.rating),
        popularity: Number(movie.popularity || 0)
    }));

    const subscriptionData = data ? Object.entries(data.subscriptionStats || {}).map(([key, value]) => ({
        name: key.charAt(0).toUpperCase() + key.slice(1), value
    })) : [];
    const genreData = data?.genreDistribution || [];
    const revenueData = data?.revenue || [];
    const activityData = data?.userActivity || [];

    return (
        <div className="dashboard-page">
            <header className="dashboard-header">
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Dashboard</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Metrics are computed from MySQL records by analytics.php.
                        {data?.generatedAt ? ` Generated ${new Date(data.generatedAt).toLocaleString()}.` : ''}
                    </Typography>
                </div>
                <div className="dashboard-badge">Admin: {currentUser?.name}</div>
            </header>

            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {loading && (
                <Box display="flex" gap={2} alignItems="center" mb={3}>
                    <CircularProgress size={20} /> Loading analytics...
                </Box>
            )}

            <div className="dashboard-stats">
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Users</span>
                    <strong>{data?.summary?.totalUsers ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Active subscribers</span>
                    <strong>{data?.summary?.activeSubscribers ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Available movies</span>
                    <strong>{data?.summary?.availableMovies ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Revenue (simulated)</span>
                    <strong>${Number(data?.summary?.totalRevenue || 0).toFixed(2)}</strong>
                </div>
            </div>

            <Box sx={styles.grid}>
                <ChartCard title="Subscription status" subtitle="Counts from the subscriptions table">
                    <ResponsiveContainer width="100%" height={260}>
                        <BarChart data={subscriptionData}>
                            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                            <XAxis dataKey="name" stroke="var(--muted)" />
                            <YAxis stroke="var(--muted)" allowDecimals={false} />
                            <Tooltip contentStyle={tooltipStyle} />
                            <Bar dataKey="value" fill="#e50914" radius={[6, 6, 0, 0]} />
                        </BarChart>
                    </ResponsiveContainer>
                </ChartCard>

                <ChartCard title="Genre distribution" subtitle="Published, available titles">
                    {genreData.length === 0 ? <Empty /> : (
                        <ResponsiveContainer width="100%" height={260}>
                            <PieChart>
                                <Pie data={genreData} dataKey="count" nameKey="name" outerRadius={90}
                                    label={(entry) => entry.name}>
                                    {genreData.map((entry, index) => (
                                        <Cell key={entry.name} fill={COLORS[index % COLORS.length]} />
                                    ))}
                                </Pie>
                                <Tooltip contentStyle={tooltipStyle} />
                            </PieChart>
                        </ResponsiveContainer>
                    )}
                </ChartCard>

                <ChartCard title="Simulated revenue" subtitle="Successful billing records, last 12 months">
                    <ResponsiveContainer width="100%" height={260}>
                        <LineChart data={revenueData}>
                            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                            <XAxis dataKey="month" stroke="var(--muted)" />
                            <YAxis stroke="var(--muted)" />
                            <Tooltip contentStyle={tooltipStyle} />
                            <Line type="monotone" dataKey="revenue" stroke="#d6a64c" strokeWidth={3}
                                dot={{ r: 3 }} />
                        </LineChart>
                    </ResponsiveContainer>
                </ChartCard>

                <ChartCard title="Registrations & views" subtitle="Monthly user activity">
                    <ResponsiveContainer width="100%" height={260}>
                        <AreaChart data={activityData}>
                            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                            <XAxis dataKey="month" stroke="var(--muted)" />
                            <YAxis stroke="var(--muted)" allowDecimals={false} />
                            <Tooltip contentStyle={tooltipStyle} />
                            <Legend />
                            <Area type="monotone" dataKey="registrations" stroke="#84b9fa"
                                fill="#84b9fa" fillOpacity={0.3} />
                            <Area type="monotone" dataKey="views" stroke="#34d399"
                                fill="#34d399" fillOpacity={0.3} />
                        </AreaChart>
                    </ResponsiveContainer>
                </ChartCard>
            </Box>

            <div className="dashboard-chart-section">
                <div className="dashboard-chart-heading">
                    <Typography variant="h6">Movie ratings & popularity</Typography>
                    <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                        Latest 12 movies from the catalogue.
                    </Typography>
                </div>
                {moviesLoading ? <Typography>Loading movies...</Typography> : chartData.length === 0 ? (
                    <Typography>Add a movie in the <Link to="/admin">Admin Panel</Link>.</Typography>
                ) : (
                    <ResponsiveContainer width="100%" height={320}>
                        <BarChart data={chartData}>
                            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                            <XAxis dataKey="name" stroke="var(--muted)" />
                            <YAxis stroke="var(--muted)" domain={[0, 10]} />
                            <Tooltip contentStyle={tooltipStyle} />
                            <Legend />
                            <Bar dataKey="rating" fill="#84b9fa" radius={[6, 6, 0, 0]} />
                            <Bar dataKey="popularity" fill="#d6a64c" radius={[6, 6, 0, 0]} />
                        </BarChart>
                    </ResponsiveContainer>
                )}
            </div>

            <Box mt={3} display="flex" gap={2} flexWrap="wrap">
                <Button variant="contained" component={Link} to="/admin">Manage movies</Button>
                <Button variant="outlined" component={Link} to="/reports">Detailed reports</Button>
            </Box>
        </div>
    );
}

function ChartCard({ title, subtitle, children }) {
    return (
        <Box sx={styles.card}>
            <Typography variant="subtitle1" fontWeight={700} gutterBottom>{title}</Typography>
            <Typography variant="caption" sx={{ color: 'var(--muted)' }}>{subtitle}</Typography>
            {children}
        </Box>
    );
}

function Empty() {
    return <Typography sx={{ p: 4, textAlign: 'center', color: 'var(--muted)' }}>No data available</Typography>;
}

const tooltipStyle = {
    background: 'var(--surface-strong)', border: '1px solid var(--border)',
    borderRadius: 8, color: 'var(--text)'
};
const styles = {
    grid: {
        display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 420px), 1fr))',
        gap: 3, mt: 3
    },
    card: {
        p: 2, background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '18px', boxShadow: 'var(--shadow)', minWidth: 0
    }
};
