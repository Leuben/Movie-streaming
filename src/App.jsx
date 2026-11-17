
import React, { Component } from 'react';
import {
    BrowserRouter as Router,
    Routes,
    Route,
    Navigate
} from 'react-router-dom';

import { ThemeProvider } from './theme/Theme';
import { DataProvider, useData } from './context/DataContent';

import Navbar from './components/Navbar';
import Home from './pages/Home';
import Dashboard from './pages/Dashboard';
import Admin from './pages/Admin';
import Movies from './pages/Movies';
import Profile from './pages/Profile';
import Subscription from './pages/Subscription';
import Login from './pages/Login';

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
                <div style={fallbackStyles.page}>
                    <h1>Something went wrong</h1>
                    <pre style={fallbackStyles.message}>
                        {this.state.error?.toString()}
                    </pre>
                </div>
            );
        }

        return this.props.children;
    }
}

const fallbackStyles = {
    page: {
        minHeight: '100vh',
        background: 'var(--bg)',
        color: 'var(--text)',
        padding: '32px'
    },
    message: {
        color: 'var(--muted)',
        whiteSpace: 'pre-wrap',
        marginTop: '16px'
    }
};

// Wait for PHP to verify the browser session before
// deciding whether the visitor can access a page.
function ProtectedRoute({ children, adminOnly = false }) {
    const { authLoading, isLoggedIn, isAdmin } = useData();

    if (authLoading) {
        return (
            <div
                role="status"
                style={{
                    padding: '48px 24px',
                    textAlign: 'center',
                    color: 'var(--text)'
                }}
            >
                Checking your session...
            </div>
        );
    }

    if (!isLoggedIn) {
        return <Navigate to="/login" replace />;
    }

    if (adminOnly && !isAdmin) {
        return <Navigate to="/" replace />;
    }

    return children;
}

export default function App() {
    return (
        <ThemeProvider>
            <DataProvider>
                <AppErrorBoundary>
                    <Router basename="/RwandaFlix">
                        <Navbar />

                        <div className="container">
                            <Routes>
                                <Route path="/" element={<Home />} />

                                <Route path="/login" element={<Login />} />

                                <Route path="/movies" element={<Movies />} />

                                <Route
                                    path="/profile"
                                    element={
                                        <ProtectedRoute>
                                            <Profile />
                                        </ProtectedRoute>
                                    }
                                />

                                <Route
                                    path="/subscription"
                                    element={
                                        <ProtectedRoute>
                                            <Subscription />
                                        </ProtectedRoute>
                                    }
                                />

                                <Route
                                    path="/dashboard"
                                    element={
                                        <ProtectedRoute adminOnly>
                                            <Dashboard />
                                        </ProtectedRoute>
                                    }
                                />

                                <Route
                                    path="/admin"
                                    element={
                                        <ProtectedRoute adminOnly>
                                            <Admin />
                                        </ProtectedRoute>
                                    }
                                />

                                <Route
                                    path="*"
                                    element={<Navigate to="/" replace />}
                                />
                            </Routes>
                        </div>
                    </Router>
                </AppErrorBoundary>
            </DataProvider>
        </ThemeProvider>
    );
}
