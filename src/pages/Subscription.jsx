import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Button, Chip, CircularProgress, Dialog, DialogActions,
    DialogContent, DialogTitle, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import './Subscription.scss';

/**
 * Plans are read from the subscription_plans MySQL table. A purchase is a
 * two-step, backend-controlled simulation: create a pending subscription and
 * billing reference, then let payment.php finalise the outcome.
 */
export default function Subscription() {
    const { listPlans, subscriptions, changeSubscription, processPayment } = useData();
    const { notify } = useNotifications();

    const [plans, setPlans] = useState([]);
    const [current, setCurrent] = useState(null);
    const [pendingPayment, setPendingPayment] = useState(null);
    const [pending, setPending] = useState(null);
    const [outcome, setOutcome] = useState('success');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const operationKey = useRef(null);

    const load = async () => {
        const [plansResult, subResult] = await Promise.all([listPlans(), subscriptions()]);
        if (plansResult.plans) setPlans(plansResult.plans);
        else setError(plansResult.error || 'Could not load plans');
        if (subResult.current) setCurrent(subResult.current);
        setPendingPayment(subResult.pendingPayment || null);
        setLoading(false);
    };

    useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

    const choosePlan = async (plan) => {
        setError('');
        if (current?.status === 'active' || current?.status === 'pending') {
            notify('Use My Plan to change or renew your subscription', 'info');
            return;
        }
        if (!operationKey.current) operationKey.current = `web-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        setPending({ plan });
    };

    const confirmPurchase = async () => {
        if (!pending || busy) return;
        const isResumedPayment = Boolean(pending.reference);
        setBusy(true);
        setError('');
        const idempotencyKey = operationKey.current || `web-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        operationKey.current = idempotencyKey;
        let reference = pending.reference;
        if (!reference) {
            const result = await changeSubscription({
                action: 'subscribe', planId: pending.plan.id, idempotencyKey
            });
            if (!result.success) {
                setBusy(false);
                setError(result.error);
                return;
            }
            reference = result.billing?.reference;
        }
        if (!reference) {
            setBusy(false);
            setError('A billing reference was not returned by the server.');
            return;
        }
        const payment = await processPayment({
            reference, outcome, ...(!isResumedPayment ? { idempotencyKey } : {})
        });
        setBusy(false);
        if (!payment.success) {
            setError(payment.error);
            return;
        }
        setPending(null);
        operationKey.current = null;
        notify(payment.message, payment.paymentStatus === 'failed' ? 'error'
            : payment.paymentStatus === 'pending' ? 'warning' : 'success');
        await load();
    };

    const closePurchase = () => {
        if (busy) return;
        setPending(null);
        operationKey.current = null;
        load();
    };

    if (loading) {
        return <Box sx={{ p: 6, textAlign: 'center' }}><CircularProgress /><Typography mt={2}>Loading plans...</Typography></Box>;
    }

    return (
        <Box className="subscription-page">
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 2, flexWrap: 'wrap', mb: 2 }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Subscription Plans</Typography>
                    <Typography className="subscription-subheading">
                        Plans, prices and features are maintained by administrators in MySQL.
                    </Typography>
                </div>
                <Button component={Link} to="/my-subscription" variant="outlined">Manage my plan</Button>
            </Box>

            {current && (
                <Alert severity="info" sx={{ mb: 3 }}>
                    Current plan: <strong>{current.planName}</strong> ({current.status})
                    {current.expiryDate ? ` — valid until ${new Date(current.expiryDate).toLocaleDateString()}` : ''}
                    . Use <Link to="/my-subscription">My Plan</Link> to manage it.
                </Alert>
            )}
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {pendingPayment && (
                <Alert severity="warning" sx={{ mb: 2 }} action={
                    <Button color="inherit" size="small" onClick={() => {
                        const listedPlan = plans.find((item) => Number(item.id) === pendingPayment.planId);
                        setPending({
                            plan: {
                                ...(listedPlan || {}),
                                id: pendingPayment.planId,
                                name: pendingPayment.planName,
                                price: pendingPayment.planPrice ?? pendingPayment.amount,
                                durationDays: pendingPayment.durationDays ?? listedPlan?.durationDays,
                            },
                            reference: pendingPayment.reference,
                            chargeAmount: pendingPayment.amount,
                        });
                    }}>Resume payment</Button>
                }>
                    A simulated {pendingPayment.transactionType} payment for {pendingPayment.planName} is pending.
                </Alert>
            )}

            {plans.length === 0 ? (
                <Alert severity="info">No plans are currently available.</Alert>
            ) : (
                <div className="subscription-options">
                    {plans.map((plan) => (
                        <div key={plan.id} className="subscription-plan-card">
                            <div>
                                <Typography variant="h6">{plan.name}</Typography>
                                <Typography className="subscription-price">
                                    ${Number(plan.price).toFixed(2)} / {plan.billingCycle}
                                </Typography>
                                <Typography variant="caption" sx={{ color: 'var(--muted)' }}>
                                    {plan.durationDays} days of access
                                </Typography>
                            </div>
                            {plan.description && (
                                <Typography variant="body2" sx={{ color: 'var(--muted)', mb: 1 }}>
                                    {plan.description}
                                </Typography>
                            )}
                            <ul className="subscription-benefits">
                                {(plan.features || []).map((feature, index) => (
                                    <li key={`${feature}-${index}`}>{feature}</li>
                                ))}
                            </ul>
                            <Button variant="contained" className="subscription-button"
                                disabled={Boolean(current) || busy}
                                onClick={() => choosePlan(plan)}>
                                {current ? 'Plan active' : `Choose ${plan.name}`}
                            </Button>
                        </div>
                    ))}
                </div>
            )}

            <Typography variant="caption" sx={{ display: 'block', mt: 3, color: 'var(--muted)' }}>
                Payments are simulated on the server. No real cards are charged.
            </Typography>

            <Dialog open={Boolean(pending)} onClose={closePurchase} fullWidth maxWidth="sm">
                <DialogTitle>Simulate payment — {pending?.plan?.name}</DialogTitle>
                <DialogContent sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: '16px !important' }}>
                    <Typography>
                        Amount: <strong>${Number(pending?.chargeAmount ?? pending?.plan?.price ?? 0).toFixed(2)}</strong>
                        {' '}({pending?.plan?.durationDays} days)
                    </Typography>
                    <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                        The server creates a pending billing reference and then finalises the payment.
                    </Typography>
                    <Chip label="Simulated transaction" color="warning" sx={{ alignSelf: 'flex-start' }} />
                    <label htmlFor="payment-outcome">Payment outcome</label>
                    <select id="payment-outcome" value={outcome} onChange={(e) => setOutcome(e.target.value)}
                        style={{
                            padding: 10, borderRadius: 8, background: 'var(--surface-strong)',
                            color: 'var(--text)', border: '1px solid var(--border)'
                        }}>
                        <option value="success">Success — activate plan</option>
                        <option value="failed">Failed — mark transaction failed</option>
                        <option value="pending">Pending — finish later</option>
                    </select>
                </DialogContent>
                <DialogActions>
                    <Button disabled={busy} onClick={closePurchase}>Cancel</Button>
                    <Button variant="contained" disabled={busy} onClick={confirmPurchase}>
                        {busy ? 'Processing...' : 'Confirm simulated payment'}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}
