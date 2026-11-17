import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';

const DataContext = createContext(null);
const API = '/RwandaFlix/api';

async function readJson(response) {
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(data.error || `Server returned HTTP ${response.status}`);
    }
    return data;
}

function asUser(user) {
    return user ? { ...user, watchlist: [], subscription: null } : null;
}

export const DataProvider = ({ children }) => {
    // NO demo movies, hardcoded posters, trailers, or video paths.
    // The database is the only source of movie records.
    const [movies, setMovies] = useState([]);
    const [moviesLoading, setMoviesLoading] = useState(true);
    const [moviesError, setMoviesError] = useState('');
    const [currentUser, setCurrentUser] = useState(null);
    const [authLoading, setAuthLoading] = useState(true);

    const refreshMovies = useCallback(async () => {
        setMoviesLoading(true);
        try {
            const response = await fetch(`${API}/movies.php`, {
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const data = await readJson(response);
            if (!Array.isArray(data.movies)) {
                throw new Error('Invalid movie list returned by server');
            }
            setMovies(data.movies);
            setMoviesError('');
            return { success: true };
        } catch (error) {
            console.error('RwandaFlix movie fetch:', error);
            setMoviesError(error.message || 'Unable to load movies');
            return { success: false, error: error.message };
        } finally {
            setMoviesLoading(false);
        }
    }, []);

    useEffect(() => {
        refreshMovies();
    }, [refreshMovies]);

    useEffect(() => {
        let cancelled = false;
        async function restoreSession() {
            try {
                const response = await fetch(`${API}/session.php`, {
                    credentials: 'same-origin',
                    cache: 'no-store'
                });
                const result = await readJson(response);
                if (!cancelled) {
                    setCurrentUser(result.authenticated ? asUser(result.user) : null);
                }
            } catch (error) {
                console.error('RwandaFlix session restore:', error);
                if (!cancelled) setCurrentUser(null);
            } finally {
                if (!cancelled) setAuthLoading(false);
            }
        }
        restoreSession();
        return () => { cancelled = true; };
    }, []);

    const login = async ({ email, password }) => {
        try {
            const response = await fetch(`${API}/login.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ email, password })
            });
            const result = await readJson(response);
            setCurrentUser(asUser(result.user));
            setAuthLoading(false);
            return { success: true, user: result.user };
        } catch (error) {
            return { success: false, error: error.message || 'Unable to log in' };
        }
    };

    const logout = async () => {
        try {
            const response = await fetch(`${API}/logout.php`, {
                method: 'POST', credentials: 'same-origin'
            });
            await readJson(response);
            setCurrentUser(null);
            return { success: true };
        } catch (error) {
            return { success: false, error: error.message || 'Unable to log out' };
        }
    };

    // This endpoint issues a one-time-for-session CSRF token to DB-confirmed admins.
    const getAdminToken = async () => {
        const response = await fetch(`${API}/admin_csrf.php`, {
            credentials: 'same-origin', cache: 'no-store'
        });
        const result = await readJson(response);
        return result.csrfToken;
    };

    const adminMutation = async (action, payload = new FormData()) => {
        try {
            const csrfToken = await getAdminToken();
            payload.set('csrf_token', csrfToken);
            payload.set('action', action);
            const response = await fetch(`${API}/admin_movie.php`, {
                method: 'POST',
                credentials: 'same-origin',
                body: payload
            });
            const result = await readJson(response);
            // Refresh from MariaDB; don't manufacture a movie in React state.
            const refreshed = await refreshMovies();
            return {
                success: true,
                movie: result.movie,
                warning: refreshed.success ? '' : 'Saved, but the movie list could not refresh.'
            };
        } catch (error) {
            return { success: false, error: error.message || 'Movie request failed' };
        }
    };

    const addMovie = (formData) => adminMutation('create', formData);
    const updateMovie = (id, formData) => {
        formData.set('id', String(id));
        return adminMutation('update', formData);
    };
    const deleteMovie = (id) => {
        const body = new FormData();
        body.set('id', String(id));
        return adminMutation('delete', body);
    };

    // These existing features remain browser-only until their own DB tables exist.
    const addToWatchlist = (id) => {
        if (!currentUser) return;
        setCurrentUser((prev) => ({
            ...prev,
            watchlist: prev.watchlist.includes(id) ? prev.watchlist : [...prev.watchlist, id]
        }));
    };
    const removeFromWatchlist = (id) => {
        if (!currentUser) return;
        setCurrentUser((prev) => ({
            ...prev,
            watchlist: prev.watchlist.filter((movieId) => movieId !== id)
        }));
    };
    const subscribe = (plan) => {
        if (!currentUser) return;
        setCurrentUser((prev) => ({ ...prev, subscription: plan }));
    };

    const featuredMovies = useMemo(() => movies.filter((movie) => movie.isFeatured), [movies]);
    const movieStats = useMemo(() => ({
        total: movies.length,
        averageRating: movies.length
            ? movies.reduce((sum, movie) => sum + Number(movie.rating), 0) / movies.length
            : 0
    }), [movies]);
    const isLoggedIn = Boolean(currentUser);
    const isAdmin = currentUser?.role === 'admin';

    return (
        <DataContext.Provider value={{
            movies,
            moviesLoading,
            moviesError,
            refreshMovies,
            featuredMovies,
            movieStats,
            addMovie,
            updateMovie,
            deleteMovie,
            addToWatchlist,
            removeFromWatchlist,
            currentUser,
            subscribe,
            login,
            logout,
            authLoading,
            isLoggedIn,
            isAdmin
        }}>
            {children}
        </DataContext.Provider>
    );
};

export const useData = () => useContext(DataContext);
    