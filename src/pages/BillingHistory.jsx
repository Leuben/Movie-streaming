import { useEffect, useState } from 'react';
import {
    Alert, Box, Chip, MenuItem, Pagination, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';

export default function BillingHistory() {
    const { billing, isAdmin } = useData();
    const [records, setRecords] = useState([]);
    const [total, setTotal] = useState(0);
    const [pages, setPages] = useState(1);
    const [page, setPage] = useState(1);
    const [filters, setFilters] = useState({ status: '', q: '', scope: isAdmin ? 'all' : 'mine' });
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        let cancelled = false;
        setLoading(true);
        const params = { page, ...filters };
        if (params.scope === 'mine') params.scope = '';
        billing(params).then((data) => {
            if (cancelled) return;
            if (data.success) {
                setRecords(data.billing || []);
                setTotal(data.total || 0);
                setPages(data.pages || 1);
                setError('');
            } else setError(data.error || 'Could not load billing records');
            setLoading(false);
        });
        return () => { cancelled = true; };
    }, [billing, filters, page]);

    const setField = (key, value) => {
        setFilters((prev) => ({ ...prev, [key]: value }));
        setPage(1);
    };

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ mb: 3 }}>
                <Typography variant="h4" component="h1" fontWeight={800}>Billing History</Typography>
                <Typography sx={{ color: 'var(--muted)' }}>
                    {total} simulated transaction record(s) from MySQL. Amounts always match stored plan prices.
                </Typography>
            </Box>

            <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 2, mb: 3 }}>
                <TextField label="Search reference / email" fullWidth value={filters.q}
                    onChange={(e) => setField('q', e.target.value)} />
                <TextField select label="Payment status" fullWidth value={filters.status}
                    onChange={(e) => setField('status', e.target.value)}>
                    <MenuItem value="">All statuses</MenuItem>
                    <MenuItem value="success">Success</MenuItem>
                    <MenuItem value="pending">Pending</MenuItem>
                    <MenuItem value="failed">Failed</MenuItem>
                </TextField>
                {isAdmin && (
                    <TextField select label="Scope" fullWidth value={filters.scope}
                        onChange={(e) => setField('scope', e.target.value)}>
                        <MenuItem value="mine">My transactions</MenuItem>
                        <MenuItem value="all">All users (admin)</MenuItem>
                    </TextField>
                )}
            </Box>

            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {loading ? (
                <Typography sx={{ p: 2 }}>Loading billing records...</Typography>
            ) : records.length === 0 ? (
                <Alert severity="info">No billing records match your filters.</Alert>
            ) : (
                <Box sx={styles.table}>
                    <Box sx={styles.headerRow}>
                        <Typography>Reference</Typography>
                        <Typography>Plan</Typography>
                        <Typography>Amount</Typography>
                        <Typography>Type</Typography>
                        <Typography>Status</Typography>
                        <Typography>Date</Typography>
                    </Box>
                    {records.map((record) => (
                        <Box key={record.id} sx={styles.row}>
                            <Typography variant="body2" sx={{ fontWeight: 700 }}>{record.reference}</Typography>
                            <Typography variant="body2">
                                {record.planName}
                                {isAdmin && record.userEmail && (
                                    <Typography variant="caption" sx={{ display: 'block', color: 'var(--muted)' }}>
                                        {record.userEmail}
                                    </Typography>
                                )}
                            </Typography>
                            <Typography variant="body2">
                                ${Number(record.amount).toFixed(2)} {record.currency}
                            </Typography>
                            <Typography variant="body2">{record.transactionType}</Typography>
                            <Chip size="small" label={record.paymentStatus}
                                color={record.paymentStatus === 'success' ? 'success'
                                    : record.paymentStatus === 'failed' ? 'error' : 'warning'} />
                            <Typography variant="body2">
                                {record.paidAt || record.createdAt
                                    ? new Date(record.paidAt || record.createdAt).toLocaleString() : '—'}
                            </Typography>
                        </Box>
                    ))}
                </Box>
            )}
            {pages > 1 && (
                <Box display="flex" justifyContent="center" mt={3}>
                    <Pagination count={pages} page={page} onChange={(_e, value) => setPage(value)} color="primary" />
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
        display: 'grid', gridTemplateColumns: 'repeat(6, minmax(130px, 1fr))',
        gap: 1, p: 2, borderBottom: '1px solid var(--border)', fontWeight: 700
    },
    row: {
        display: 'grid', gridTemplateColumns: 'repeat(6, minmax(130px, 1fr))',
        gap: 1, p: 2, alignItems: 'center', borderBottom: '1px solid var(--border)'
    }
};
