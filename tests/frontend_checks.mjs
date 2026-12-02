/**
 * Dependency-free frontend regression checks.
 * Run: node tests/frontend_checks.mjs
 * Verifies source invariants that protect against reintroducing browser-only
 * demo data, hardcoded plans, missing routes, or unwired UI requirements.
 */
import { readFileSync, writeFileSync, existsSync, readdirSync, mkdtempSync } from 'node:fs';
import { resolve, join } from 'node:path';
import { tmpdir } from 'node:os';

const root = resolve(new URL('..', import.meta.url).pathname);
const read = (file) => readFileSync(resolve(root, file), 'utf8');

const results = [];
const check = (name, condition, detail = '') => {
    results.push({ name, status: condition ? 'PASS' : 'FAIL', detail });
    console.log(`[${condition ? 'PASS' : 'FAIL'}] ${name}${detail ? ` — ${detail}` : ''}`);
};

const app = read('src/App.jsx');
const data = read('src/context/DataContent.jsx');
const movies = read('src/pages/Movies.jsx');
const subscription = read('src/pages/Subscription.jsx');
const movieCard = read('src/components/MovieCard.jsx');
const form = read('src/components/MovieForm.jsx');
const profile = read('src/pages/Profile.jsx');
const watchlist = read('src/pages/Watchlist.jsx');
const dashboard = read('src/pages/Dashboard.jsx');
const reports = read('src/pages/Reports.jsx');
const notification = read('src/context/NotificationContext.jsx');
const validation = read('src/utils/validation.js');
const theme = read('src/theme/Theme.jsx');
const deployed = read('/var/www/html/RwandaFlix/index.html');

// --- Routing and guards ---
const routes = [
    '/', '/movies', '/genres', '/actors', '/login', '/register', '/profile',
    '/watchlist', '/recommendations', '/subscription', '/my-subscription',
    '/billing', '/dashboard', '/admin', '/admin/users', '/reports'
];
routes.forEach((route) => check(`route ${route} declared`, app.includes(`path="${route}"`)));
check('404 catch-all route declared', app.includes('path="*"'));
check('protected route component used', app.includes('ProtectedRoute'));
check('admin guard used', app.includes('adminOnly'));
check('theme provider wraps application', app.includes('<ThemeProvider>'));
check('notification provider wraps application', app.includes('<NotificationProvider>'));
check('error boundary present', app.includes('AppErrorBoundary'));

// --- Single source of truth: PHP APIs ---
['movies.php', 'movie.php', 'session.php', 'login.php', 'register.php', 'watchlist.php',
    'viewing.php', 'recommendations.php', 'subscriptions.php', 'subscription_plans.php',
    'payment.php', 'billing.php', 'analytics.php', 'admin_movie.php', 'audit.php']
    .forEach((endpoint) => check(`data layer calls ${endpoint}`, data.includes(endpoint)));
check('CSRF token managed in data layer', data.includes('ensureCsrf') && data.includes('csrf_token'));
check('no browser-only demo movie state', !data.includes('const DEMO') && !data.includes('demoMovies'));

// --- Search / filters / pagination ---
['q', 'genre', 'minRating', 'year', 'sort', 'page', 'order']
    .forEach((param) => check(`catalog sends ${param} parameter`, movies.includes(param)));
check('pagination control rendered', movies.includes('<Pagination'));

// --- Dialogs and media ---
check('details dialog uses MUI Dialog', movieCard.includes('<Dialog'));
check('movie player records simulated viewing', movieCard.includes('recordView'));
check('trailer link uses HTTPS allow-list', movieCard.includes('youtube.com') && movieCard.includes("protocol === 'https:'"));
check('movie form validates poster/video', form.includes('validateFile') && form.includes('validateVideo'));
check('movie form supports extended fields', ['releaseDate', 'runtimeMinutes', 'language', 'trailerUrl', 'publicationStatus']
    .every((field) => form.includes(field)));
check('movie form supports cast and thumbnails', form.includes('actorIds') && form.includes('thumbnails'));

// --- Subscriptions and billing ---
check('subscription page reads DB plans', subscription.includes('listPlans') && !subscription.includes("const plans = ["));
check('subscription page finalises simulated outcomes through payment API', subscription.includes('processPayment')
    && subscription.includes('reference, outcome, idempotencyKey') && !subscription.includes('paymentOutcome:'));
check('watchlist page supports filters', ['genre', 'minRating', 'fromDate', 'toDate']
    .every((field) => watchlist.includes(field)));
check('profile page edits DB profile and password', profile.includes('updateProfile') && profile.includes('changePassword'));

// --- Analytics charts ---
['BarChart', 'LineChart', 'AreaChart', 'PieChart']
    .forEach((chart) => check(`dashboard renders ${chart}`, dashboard.includes(chart)));
check('reports renders subscription trends', reports.includes('subscriptionTrends'));
check('reports renders audit trail', reports.includes('auditTrail'));

// --- Security / UX ---
check('MUI Snackbar notifications wired', notification.includes('<Snackbar') && notification.includes('<Alert'));
check('validation helpers exported', ['validateEmail', 'validateNewPassword', 'validateUsername', 'validateFile', 'validateVideo']
    .every((fn) => validation.includes(fn)));
check('theme persists choice', theme.includes('localStorage'));

// --- Deployed artifact ---
check('deployed index.html exists', existsSync(resolve(root, '/var/www/html/RwandaFlix/index.html')));
const assets = readdirSync('/var/www/html/RwandaFlix/assets');
check('deployed JS bundles present', assets.some((name) => name.endsWith('.js')));
check('deployed CSS bundle present', assets.some((name) => name.endsWith('.css')));
check('deployed HTML references hashed assets', /assets\/index-[A-Za-z0-9_-]+\.js/.test(deployed));

const failed = results.filter((result) => result.status === 'FAIL').length;
const passed = results.length - failed;
const resultDir = mkdtempSync(join(tmpdir(), 'rwandaflix-frontend-'));
const resultPath = resolve(resultDir, 'frontend_results.json');
writeFileSync(resultPath, JSON.stringify({
    passed, failed, results
}, null, 2));
console.log(`\nFrontend checks: ${passed} passed, ${failed} failed. Results written to ${resultPath}`);
process.exit(failed > 0 ? 1 : 0);
