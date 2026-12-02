import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Chip, CircularProgress, MenuItem, Pagination, TextField, Typography
} from '@mui/material';
import {
    Bar, BarChart, CartesianGrid, Legend, Line, LineChart,
    ResponsiveContainer, Tooltip, XAxis, YAxis
} from 'recharts';
import { useData } from '../context/DataContent';
import './Dashboard.scss';

const tooltipStyle = {
    background: 'var(--surface-strong)', border: '1px solid var(--border)',
    borderRadius: 8, color: 'var(--text)'
};

export default function Reports() {
    const { analytics, auditTrail, isAdmin, isLoggedIn } = useData();

    const [data, setData] = useState(null);
    const [entries, setEntries] = useState([]);
    const [pages, setPages] = useState(1);
    const [page, setPage] = useState(1);
    const [filters, setFilters] = useState({ action: '', q: '' });
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        if (!isAdmin) { setLoading(false); return undefined; }
        let cancelled = false;
        analytics().then((result) => {
            if (cancelled) return;
            if (result.summary) setData(result);
            else setError(result.error || 'Analytics unavailable');
            setLoading(false);
        });
        return () => { cancelled = true; };
    }, [isAdmin, analytics]);

    useEffect(() => {
        if (!isAdmin) return undefined;
        let cancelled = false;
        auditTrail({ page, ...filters }).then((result) => {
            if (cancelled) return;
            if (result.entries) {
                setEntries(result.entries);
                setPages(result.pages || 1);
            } else setError(result.error || 'Audit trail unavailable');
        });
        return () => { cancelled = true; };
    }, [isAdmin, auditTrail, filters, page]);

    if (!isLoggedIn) {
        return <Alert severity="warning" sx={{ m: 3 }}>Please <Link to="/login">sign in</Link>.</Alert>;
    }
    if (!isAdmin) {
        return <Alert severity="error" sx={{ m: 3 }}>Administrator access required.</Alert>;
    }

    const trends = data?.subscriptionTrends;
    const trendData = trends?.months?.map((month, index) => ({
        month,
        initial: trends.initial?.[index] ?? 0,
        renewal: trends.renewal?.[index] ?? 0,
        upgrade: trends.upgrade?.[index] ?? 0,
        downgrade: trends.downgrade?.[index] ?? 0,
        cancel: trends.cancel?.[index] ?? 0,
    })) || [];

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ mb: 3 }}>
                <Typography variant="h4" component="h1" fontWeight={800}>Reports & Audit Trail</Typography>
                <Typography sx={{ color: 'var(--muted)' }}>
                    All figures and events are derived from MySQL. Revenue counts successful payments only.
                </Typography>
            </Box>
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {loading && (
                <Box display="flex" alignItems="center" gap={2} mb={3}>
                    <CircularProgress size={20} /> Loading reports...
                </Box>
            )}

            <div className="dashboard-stats">
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Total views</span>
                    <strong>{data?.summary?.totalViews ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Popular genre</span>
                    <strong>{data?.summary?.popularGenre ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Active subscriptions</span>
                    <strong>{data?.summary?.activeSubscriptions ?? '—'}</strong>
                </div>
                <div className="dashboard-stat-card">
                    <span className="dashboard-stat-label">Monthly plans</span>
                    <strong>{trends?.planTypes?.monthly ?? '—'}</strong>
                </div>
            </div>

            <Box sx={styles.grid}>
                <Card title="Subscription trends" subtitle="Changes by month">
                    {trendData.length === 0 ? <Empty /> : (
                        <ResponsiveContainer width="100%" height={280}>
                            <LineChart data={trendData}>
                                <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                                <XAxis dataKey="month" stroke="var(--muted)" />
                                <YAxis stroke="var(--muted)" allowDecimals={false} />
                                <Tooltip contentStyle={tooltipStyle} />
                                <Legend />
                                <Line type="monotone" dataKey="initial" stroke="#e50914" />
                                <Line type="monotone" dataKey="renewal" stroke="#34d399" />
                                <Line type="monotone" dataKey="upgrade" stroke="#84b9fa" />
                                <Line type="monotone" dataKey="downgrade" stroke="#d6a64c" />
                                <Line type="monotone" dataKey="cancel" stroke="#f472b6" />
                            </LineChart>
                        </ResponsiveContainer>
                    )}
                </Card>

                <Card title="Content performance" subtitle="Views by movie (top 10)">
                    {(data?.contentPerformance || []).length === 0 ? <Empty /> : (
                        <ResponsiveContainer width="100%" height={280}>
                            <BarChart data={data.contentPerformance} layout="vertical" margin={{ left: 10 }}>
                                <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                                <XAxis type="number" stroke="var(--muted)" allowDecimals={false} />
                                <YAxis type="category" dataKey="title" width={110} stroke="var(--muted)" />
                                <Tooltip contentStyle={tooltipStyle} />
                                <Bar dataKey="views" fill="#d6a64c" radius={[0, 6, 6, 0]} />
                            </BarChart>
                        </ResponsiveContainer>
                    )}
                </Card>

                <Card title="Popular movies" subtitle="Viewing history and watchlist adds">
                    {(data?.popularMovies || []).length === 0 ? <Empty /> : (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                            {data.popularMovies.map((movie) => (
                                <Box key={movie.id} sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                                    <img src={movie.poster} alt="" style={{ width: 34, height: 48, objectFit: 'cover', borderRadius: 4 }} />
                                    <Typography variant="body2" flex={1}>{movie.title}</Typography>
                                    <Chip size="small" label={`${movie.views} views`} />
                                    <Chip size="small" label={`${movie.watchlist_adds} saves`} />
                                </Box>
                            ))}
                        </Box>
                    )}
                </Card>

                <Card title="Revenue by month" subtitle="Simulated successful payments">
                    {(data?.revenue || []).length === 0 ? <Empty /> : (
                        <ResponsiveContainer width="100%" height={280}>
                            <BarChart data={data.revenue}>
                                <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" />
                                <XAxis dataKey="month" stroke="var(--muted)" />
                                <YAxis stroke="var(--muted)" />
                                <Tooltip contentStyle={tooltipStyle} />
                                <Bar dataKey="revenue" fill="#34d399" radius={[6, 6, 0, 0]} />
                            </BarChart>
                        </ResponsiveContainer>
                    )}
                </Card>
            </Box>

            <Box sx={{ ...styles.card, mt: 3 }}>
                <Typography variant="h6" gutterBottom>Audit trail</Typography>
                <Typography variant="body2" sx={{ color: 'var(--muted)', mb: 2 }}>
                    Every administrative and account mutation is recorded with an actor, entity and timestamp.
                </Typography>
                <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 2, mb: 2 }}>
                    <TextField label="Filter by action" value={filters.action} fullWidth
                        onChange={(e) => { setFilters({ ...filters, action: e.target.value }); setPage(1); }} />
                    <TextField select label="Entity / actor" value={filters.q} fullWidth
                        onChange={(e) => { setFilters({ ...filters, q: e.target.value }); setPage(1); }}>
                        <MenuItem value="">All</MenuItem>
                        <MenuItem value="movie">Movie</MenuItem>
                        <MenuItem value="billing">Billing</MenuItem>
                        <MenuItem value="user">User</MenuItem>
                        <MenuItem value="subscription">Subscription</MenuItem>
                        <MenuItem value="plan">Plan</MenuItem>
                    </TextField>
                </Box>
                {entries.length === 0 ? (
                    <Alert severity="info">No audit entries match your filters.</Alert>
                ) : (
                    <Box sx={{ overflowX: 'auto' }}>
                        {entries.map((entry) => (
                            <Box key={entry.id} sx={styles.auditRow}>
                                <Chip size="small" label={entry.action} color="primary" />
                                <Typography variant="body2">{entry.entity_type} #{entry.entity_id}</Typography>
                                <Typography variant="body2">{entry.actor_name || 'System'}</Typography>
                                <Typography variant="caption" sx={{ color: 'var(--muted)' }}>{entry.ip}</Typography>
                                <Typography variant="body2">{new Date(entry.created_at).toLocaleString()}</Typography>
                            </Box>
                        ))}
                    </Box>
                )}
                {pages > 1 && (
                    <Box display="flex" justifyContent="center" mt={2}>
                        <Pagination count={pages} page={page} onChange={(_e, value) => setPage(value)} color="primary" />
                    </Box>
                )}
            </Box>
        </Box>
    );
}

function Card({ title, subtitle, children }) {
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

const styles = {
    grid: {
        display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 420px), 1fr))', gap: 3
    },
    card: {
        p: 2, background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '18px', boxShadow: 'var(--shadow)', minWidth: 0
    },
    auditRow: {
        display: 'grid', gridTemplateColumns: 'repeat(5, minmax(120px, 1fr))',
        gap: 1, alignItems: 'center', borderBottom: '1px solid var(--border)', padding: '10px 0'
    }
};
