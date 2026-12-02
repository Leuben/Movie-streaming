import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Button, Chip, CircularProgress, Dialog, DialogActions,
    DialogContent, DialogTitle, Divider, MenuItem, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';

export default function MySubscription() {
    const {
        currentUser, subscriptions, listPlans, changeSubscription, processPayment
    } = useData();
    const { notify } = useNotifications();

    const [current, setCurrent] = useState(null);
    const [pendingPayment, setPendingPayment] = useState(null);
    const [history, setHistory] = useState([]);
    const [changes, setChanges] = useState([]);
    const [plans, setPlans] = useState([]);
    const [targetPlan, setTargetPlan] = useState('');
    const [pending, setPending] = useState(null);
    const [busy, setBusy] = useState(false);
    const [paymentOutcome, setPaymentOutcome] = useState('success');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const operationKey = useRef(null);
    const activeUserId = useRef(currentUser?.id);
    const cancellationStorageKey = currentUser?.id
        ? `rwandaflix:pending-cancellation:${currentUser.id}` : null;
    const readSavedCancellation = () => {
        if (!cancellationStorageKey) return null;
        try {
            const saved = JSON.parse(localStorage.getItem(cancellationStorageKey) || 'null');
            return saved && Number.isInteger(Number(saved.subscriptionId))
                && typeof saved.idempotencyKey === 'string' ? saved : null;
        } catch { return null; }
    };

    const load = async () => {
        const requestedUserId = currentUser?.id;
        const [subResult, planResult] = await Promise.all([subscriptions(), listPlans()]);
        if (activeUserId.current !== requestedUserId) return;
        if (subResult.current) setCurrent(subResult.current);
        else setCurrent(null);
        setPendingPayment(subResult.pendingPayment || null);
        setHistory(subResult.history || []);
        setChanges(subResult.changes || []);
        if (planResult.plans) setPlans(planResult.plans);
        setLoading(false);
    };

    useEffect(() => {
        activeUserId.current = currentUser?.id;
        setCurrent(null);
        setPendingPayment(null);
        setHistory([]);
        setChanges([]);
        setPending(null);
        setError('');
        operationKey.current = null;
        setLoading(true);
        load();
        /* eslint-disable-next-line */
    }, [currentUser?.id]);

    const startChange = (action) => {
        setError('');
        if (action === 'cancel') {
            const subscriptionId = Number(current?.id);
            const saved = readSavedCancellation();
            const idempotencyKey = saved && Number(saved.subscriptionId) === subscriptionId
                ? saved.idempotencyKey
                : `cancel-${currentUser.id}-${subscriptionId}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
            localStorage.setItem(cancellationStorageKey, JSON.stringify({ subscriptionId, idempotencyKey }));
            operationKey.current = idempotencyKey;
            setPending({ action, subscriptionId });
            return;
        }
        operationKey.current = `change-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
        if (action === 'renew') {
            setPending({ action });
            return;
        }
        if (!targetPlan) {
            setError('Select a plan first.');
            return;
        }
        setPending({ action, plan: plans.find((plan) => plan.id === Number(targetPlan)) });
    };

    const confirmChange = async () => {
        if (!pending || busy) return;
        setBusy(true);
        setError('');
        const idempotencyKey = operationKey.current || `change-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
        operationKey.current = idempotencyKey;
        let result = null;
        let reference = pending.reference;
        let completionMessage = '';
        if (!reference) {
            const payload = { action: pending.action, idempotencyKey };
            if (pending.plan) payload.planId = pending.plan.id;
            if (pending.action === 'cancel') payload.subscriptionId = pending.subscriptionId;
            result = await changeSubscription(payload);
            if (!result.success) {
                setBusy(false);
                setError(result.error);
                return;
            }
            reference = result.billing?.reference;
        }
        if (reference) {
            const payment = await processPayment({
                reference, outcome: paymentOutcome, ...(!pending.reference ? { idempotencyKey } : {})
            });
            if (!payment.success) {
                setBusy(false);
                setError(payment.error);
                return;
            }
            completionMessage = payment.message || '';
            if (payment.paymentStatus === 'pending') {
                setBusy(false);
                setPending(null);
                operationKey.current = null;
                notify(payment.message, 'warning');
                await load();
                return;
            }
        }
        setBusy(false);
        setPending(null);
        if (pending.action === 'cancel' && cancellationStorageKey) {
            const saved = readSavedCancellation();
            if (saved && Number(saved.subscriptionId) === Number(pending.subscriptionId)
                && saved.idempotencyKey === idempotencyKey) localStorage.removeItem(cancellationStorageKey);
        }
        operationKey.current = null;
        setTargetPlan('');
        notify(completionMessage || result?.message || 'Subscription updated',
            completionMessage.includes('failed') ? 'error' : 'success');
        await load();
    };

    if (loading) {
        return <Box sx={{ p: 6, textAlign: 'center' }}><CircularProgress /><Typography mt={2}>Loading subscription...</Typography></Box>;
    }

    const otherPlans = plans.filter((plan) => !current || plan.id !== current.planId);

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 2, flexWrap: 'wrap', mb: 3 }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>My Subscription</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Plan changes are calculated and recorded by the PHP backend.
                    </Typography>
                </div>
                <Button component={Link} to="/billing" variant="outlined">Billing history</Button>
            </Box>
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {pendingPayment && (
                <Alert severity="warning" sx={{ mb: 2 }} action={
                    <Button color="inherit" size="small" onClick={() => setPending({
                        action: 'resume', reference: pendingPayment.reference, plan: plans.find((item) => Number(item.id) === pendingPayment.planId)
                    })}>Resume payment</Button>
                }>
                    A simulated {pendingPayment.transactionType} payment for {pendingPayment.planName} is pending.
                </Alert>
            )}
            {!current && readSavedCancellation() && (
                <Alert severity="info" sx={{ mb: 2 }} action={
                    <Button color="inherit" size="small" onClick={() => {
                        const saved = readSavedCancellation();
                        if (saved) {
                            operationKey.current = saved.idempotencyKey;
                            setPending({ action: 'cancel', subscriptionId: Number(saved.subscriptionId) });
                        }
                    }}>Retry cancellation</Button>
                }>
                    A cancellation response was interrupted. Retry safely with the original request key.
                </Alert>
            )}

            <Box sx={styles.card}>
                {current ? (
                    <>
                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 2, flexWrap: 'wrap' }}>
                            <div>
                                <Typography variant="h5" fontWeight={800}>{current.planName}</Typography>
                                <Typography sx={{ color: 'var(--muted)' }}>
                                    ${Number(current.price || 0).toFixed(2)} / {current.billingCycle}
                                </Typography>
                            </div>
                            <Chip color={current.status === 'active' ? 'success' : 'warning'}
                                label={current.status.toUpperCase()} />
                        </Box>
                        <Box sx={styles.details}>
                            <div><Typography variant="caption">Start date</Typography><Typography>{current.startDate || '—'}</Typography></div>
                            <div><Typography variant="caption">Expiry date</Typography><Typography>{current.expiryDate || '—'}</Typography></div>
                            <div><Typography variant="caption">Renewal date</Typography><Typography>{current.renewalDate || '—'}</Typography></div>
                        </Box>
                        <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 2 }}>
                            <Button variant="contained" onClick={() => startChange('renew')} disabled={busy}>
                                Renew plan
                            </Button>
                            <Button variant="outlined" onClick={() => startChange('cancel')} disabled={busy}>
                                Cancel subscription
                            </Button>
                        </Box>
                    </>
                ) : (
                    <>
                        <Alert severity="info" sx={{ mb: 2 }}>You do not have an active subscription.</Alert>
                        <Button variant="contained" component={Link} to="/subscription">Browse plans</Button>
                    </>
                )}
            </Box>

            {current && otherPlans.length > 0 && (
                <Box sx={styles.card}>
                    <Typography variant="h6" gutterBottom>Upgrade or downgrade</Typography>
                    <Typography variant="body2" sx={{ color: 'var(--muted)', mb: 2 }}>
                        The billing adjustment is computed from the database prices on the server.
                    </Typography>
                    <Box sx={{ display: 'flex', gap: 2, flexWrap: 'wrap', alignItems: 'center' }}>
                        <TextField select label="New plan" value={targetPlan} sx={{ minWidth: 220 }}
                            onChange={(e) => setTargetPlan(e.target.value)}>
                            {otherPlans.map((plan) => (
                                <MenuItem key={plan.id} value={plan.id}>
                                    {plan.name} — ${Number(plan.price).toFixed(2)}
                                </MenuItem>
                            ))}
                        </TextField>
                        <Button variant="outlined" disabled={!targetPlan || busy}
                            onClick={() => startChange(
                                plans.find((p) => p.id === Number(targetPlan))?.price > current.price
                                    ? 'upgrade' : 'downgrade'
                            )}>
                            Apply change
                        </Button>
                    </Box>
                </Box>
            )}

            <Box sx={styles.card}>
                <Typography variant="h6" gutterBottom>Subscription history</Typography>
                {history.length === 0 ? (
                    <Typography sx={{ color: 'var(--muted)' }}>No subscription records yet.</Typography>
                ) : (
                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                        {history.map((item) => (
                            <Box key={item.id} sx={styles.row}>
                                <Typography>{item.planName}</Typography>
                                <Chip size="small" label={item.status} />
                                <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                                    {item.startDate || '—'} → {item.expiryDate || item.cancelledAt || '—'}
                                </Typography>
                            </Box>
                        ))}
                    </Box>
                )}
                {changes.length > 0 && (
                    <>
                        <Divider sx={{ my: 2, borderColor: 'var(--border)' }} />
                        <Typography variant="subtitle2" gutterBottom>Plan changes</Typography>
                        {changes.map((change) => (
                            <Typography key={change.id} variant="body2" sx={{ color: 'var(--muted)' }}>
                                {change.changeType}: {change.previousPlan || 'none'} → {change.newPlan}
                                {' '}(adjustment ${Number(change.billingAdjustment || 0).toFixed(2)})
                            </Typography>
                        ))}
                    </>
                )}
            </Box>

            <Dialog open={Boolean(pending)} onClose={() => !busy && setPending(null)}>
                <DialogTitle>Confirm subscription change</DialogTitle>
                <DialogContent>
                    <Typography>
                        {pending?.action === 'cancel'
                            ? 'Cancel your current subscription? Access ends immediately; history is preserved.'
                            : pending?.action === 'renew'
                                ? 'Renew your plan for another billing period?'
                                : pending?.reference
                                    ? `Finish the pending payment for ${pending?.plan?.name || pendingPayment?.planName || 'your subscription'}?`
                                : `Change to ${pending?.plan?.name}? A billing adjustment will be recorded.`}
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'var(--muted)', mt: 1 }}>
                        Payment is simulated and finalised by the backend.
                    </Typography>
                    {pending?.action !== 'cancel' && (
                        <TextField select label="Simulated payment outcome" value={paymentOutcome}
                            onChange={(event) => setPaymentOutcome(event.target.value)}>
                            <MenuItem value="success">Success</MenuItem>
                            <MenuItem value="failed">Failed</MenuItem>
                            <MenuItem value="pending">Pending</MenuItem>
                        </TextField>
                    )}
                </DialogContent>
                <DialogActions>
                    <Button disabled={busy} onClick={() => setPending(null)}>Cancel</Button>
                    <Button variant="contained" disabled={busy} onClick={confirmChange}>
                        {busy ? 'Processing...' : 'Confirm'}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

const styles = {
    card: {
        p: 3, mb: 3, background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '20px', boxShadow: 'var(--shadow)'
    },
    details: {
        display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))',
        gap: 2, mt: 3
    },
    row: {
        display: 'flex', alignItems: 'center', gap: 2, flexWrap: 'wrap',
        borderBottom: '1px solid var(--border)', pb: 1
    }
};
