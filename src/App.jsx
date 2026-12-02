import React, { Component } from 'react';
import { BrowserRouter as Router, Routes, Route, Navigate } from 'react-router-dom';
import { Alert, Box, Button, Typography } from '@mui/material';

import { ThemeProvider } from './theme/Theme';
import { NotificationProvider } from './context/NotificationContext';
import { DataProvider, useData } from './context/DataContent';

import Navbar from './components/Navbar';
import Footer from './components/Footer';
import Home from './pages/Home';
import Movies from './pages/Movies';
import Login from './pages/Login';
import Register from './pages/Register';
import Profile from './pages/Profile';
import Watchlist from './pages/Watchlist';
import Recommendations from './pages/Recommendations';
import Subscription from './pages/Subscription';
import MySubscription from './pages/MySubscription';
import BillingHistory from './pages/BillingHistory';
import Genres from './pages/Genres';
import Actors from './pages/Actors';
import Dashboard from './pages/Dashboard';
import Admin from './pages/Admin';
import Users from './pages/Users';
import Reports from './pages/Reports';
import NotFound from './pages/NotFound';

class AppErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { hasError: false, error: null };
    }

    static getDerivedStateFromError(error) {
        return { hasError: true, error };
    }

    render() {
        if (this.state.hasError) {
            return (
                <Box sx={{ minHeight: '60vh', p: 4, color: 'var(--text)' }}>
                    <Typography variant="h4" gutterBottom>Something went wrong</Typography>
                    <Typography component="pre" sx={{ whiteSpace: 'pre-wrap', color: 'var(--muted)' }}>
                        {this.state.error?.toString()}
                    </Typography>
                </Box>
            );
        }
        return this.props.children;
    }
}

function SessionStatus() {
    const { sessionError, refreshSession } = useData();
    if (!sessionError) return null;
    return (
        <Alert severity="error" sx={{ mx: 2, mt: 2 }}
            action={<Button color="inherit" size="small" onClick={refreshSession}>Retry</Button>}>
            {sessionError}
        </Alert>
    );
}

function ProtectedRoute({ children, adminOnly = false }) {
    const { authLoading, isLoggedIn, isAdmin } = useData();

    if (authLoading) {
        return (
            <Box role="status" sx={{ p: 6, textAlign: 'center', color: 'var(--text)' }}>
                Checking your session...
            </Box>
        );
    }
    if (!isLoggedIn) return <Navigate to="/login" replace />;
    if (adminOnly && !isAdmin) return <Navigate to="/forbidden" replace />;
    return children;
}

export default function App() {
    return (
        <ThemeProvider>
            <NotificationProvider>
                <DataProvider>
                    <AppErrorBoundary>
                        <Router basename="/RwandaFlix">
                            <Navbar />
                            <SessionStatus />
                            <Box component="main" className="container">
                                <Routes>
                                    <Route path="/" element={<Home />} />
                                    <Route path="/movies" element={<Movies />} />
                                    <Route path="/genres" element={<Genres />} />
                                    <Route path="/actors" element={<Actors />} />
                                    <Route path="/login" element={<Login />} />
                                    <Route path="/register" element={<Register />} />
                                    <Route path="/forbidden" element={<NotFound forbidden />} />

                                    <Route path="/profile" element={<ProtectedRoute><Profile /></ProtectedRoute>} />
                                    <Route path="/watchlist" element={<ProtectedRoute><Watchlist /></ProtectedRoute>} />
                                    <Route path="/recommendations" element={<ProtectedRoute><Recommendations /></ProtectedRoute>} />
                                    <Route path="/subscription" element={<ProtectedRoute><Subscription /></ProtectedRoute>} />
                                    <Route path="/my-subscription" element={<ProtectedRoute><MySubscription /></ProtectedRoute>} />
                                    <Route path="/billing" element={<ProtectedRoute><BillingHistory /></ProtectedRoute>} />

                                    <Route path="/dashboard" element={<ProtectedRoute adminOnly><Dashboard /></ProtectedRoute>} />
                                    <Route path="/admin" element={<ProtectedRoute adminOnly><Admin /></ProtectedRoute>} />
                                    <Route path="/admin/users" element={<ProtectedRoute adminOnly><Users /></ProtectedRoute>} />
                                    <Route path="/reports" element={<ProtectedRoute adminOnly><Reports /></ProtectedRoute>} />

                                    <Route path="*" element={<NotFound />} />
                                </Routes>
                            </Box>
                            <Footer />
                        </Router>
                    </AppErrorBoundary>
                </DataProvider>
            </NotificationProvider>
        </ThemeProvider>
    );
}
