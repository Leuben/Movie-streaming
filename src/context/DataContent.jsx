import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { apiRequest, resetApiSession, SESSION_EXPIRED_EVENT } from '../api/client';

const DataContext = createContext(null);

const wrap = (fn) => async (...args) => {
    try {
        const data = await fn(...args);
        return { success: true, ...data };
    } catch (error) {
        return { success: false, error: error.message || 'Request failed' };
    }
};

export const DataProvider = ({ children }) => {
    const [movies, setMovies] = useState([]);
    const [moviesLoading, setMoviesLoading] = useState(true);
    const [moviesError, setMoviesError] = useState('');
    const [currentUser, setCurrentUser] = useState(null);
    const [authLoading, setAuthLoading] = useState(true);
    const [sessionError, setSessionError] = useState('');
    const [watchlist, setWatchlist] = useState([]);
    const [watchlistError, setWatchlistError] = useState('');

    const refreshMovies = useCallback(async (params = {}) => {
        setMoviesLoading(true);
        try {
            const query = new URLSearchParams();
            Object.entries(params).forEach(([key, value]) => {
                if (value !== '' && value !== undefined && value !== null && value !== 'All') {
                    query.set(key, String(value));
                }
            });
            const suffix = query.toString() ? `?${query}` : '';
            const data = await apiRequest(`movies.php${suffix}`);
            if (!Array.isArray(data.movies)) throw new Error('Invalid movie list returned by server');
            setMovies(data.movies);
            setMoviesError('');
            return { success: true, ...data };
        } catch (error) {
            setMoviesError(error.message || 'Unable to load movies');
            return { success: false, error: error.message };
        } finally {
            setMoviesLoading(false);
        }
    }, []);

    const refreshSession = useCallback(async () => {
        try {
            const data = await apiRequest('session.php');
            setCurrentUser(data.authenticated ? data.user : null);
            setSessionError('');
            return data;
        } catch (error) {
            setCurrentUser(null);
            setSessionError(error.message || 'Unable to verify your session.');
            return { authenticated: false, error: error.message || 'Unable to verify your session.' };
        } finally {
            setAuthLoading(false);
        }
    }, []);

    useEffect(() => { refreshMovies(); }, [refreshMovies]);
    useEffect(() => { refreshSession(); }, [refreshSession]);

    useEffect(() => {
        const onSessionExpired = () => {
            resetApiSession();
            setCurrentUser(null);
            setWatchlist([]);
            setSessionError('Your session expired. Sign in again to continue.');
        };
        window.addEventListener(SESSION_EXPIRED_EVENT, onSessionExpired);
        return () => window.removeEventListener(SESSION_EXPIRED_EVENT, onSessionExpired);
    }, []);

    const refreshWatchlist = useCallback(async () => {
        try {
            const data = await apiRequest('watchlist.php');
            setWatchlist(data.watchlist || []);
            setWatchlistError('');
            return { success: true, watchlist: data.watchlist || [] };
        } catch (error) {
            setWatchlistError(error.message || 'Unable to load your watchlist.');
            return { success: false, error: error.message || 'Unable to load your watchlist.' };
        }
    }, []);

    useEffect(() => {
        if (currentUser) refreshWatchlist();
        else setWatchlist([]);
    }, [currentUser, refreshWatchlist]);

    const login = wrap(async ({ email, password }) => {
        resetApiSession();
        const data = await apiRequest('login.php', { method: 'POST', json: { email, password } });
        setCurrentUser(data.user || null);
        setSessionError('');
        setAuthLoading(false);
        return data;
    });

    const register = wrap(async (payload) => {
        resetApiSession();
        const data = await apiRequest('register.php', { method: 'POST', json: payload });
        setCurrentUser(data.user || null);
        setSessionError('');
        setAuthLoading(false);
        return data;
    });

    const logout = wrap(async () => {
        const data = await apiRequest('logout.php', { method: 'POST', csrf: true });
        resetApiSession();
        setCurrentUser(null);
        setSessionError('');
        setWatchlist([]);
        setWatchlistError('');
        return data;
    });

    /* ---------------------------- catalog ---------------------------- */
    const catalog = wrap(async (params = {}) => apiRequest(`movies.php?${new URLSearchParams(
        Object.entries(params).filter(([, value]) => value && value !== 'All')
    )}`));
    const getMovie = wrap(async (id) => apiRequest(`movie.php?id=${encodeURIComponent(id)}`));

    /* ------------------------ movie administration ---------------------- */
    const saveMovie = wrap(async ({ id, form }) => {
        form.set('action', id ? 'update' : 'create');
        if (id) form.set('id', String(id));
        const data = await apiRequest('admin_movie.php', { method: 'POST', form, csrf: true });
        await refreshMovies();
        return data;
    });
    const archiveMovie = wrap(async (id) => {
        const data = await apiRequest('admin_movie.php', {
            method: 'POST', json: { action: 'archive', id }, csrf: true
        });
        await refreshMovies();
        return data;
    });
    const restoreMovie = wrap(async (id) => {
        const data = await apiRequest('admin_movie.php', {
            method: 'POST', json: { action: 'restore', id }, csrf: true
        });
        await refreshMovies();
        return data;
    });
    const setMovieStatus = wrap(async (id, publicationStatus, availability) => {
        const data = await apiRequest('admin_movie.php', {
            method: 'POST', json: { action: 'status', id, publicationStatus, availability }, csrf: true
        });
        await refreshMovies();
        return data;
    });
    const adminMovies = wrap(async () => apiRequest('admin_movie.php'));

    /* ------------------------- genres / actors -------------------------- */
    const listGenres = wrap(async () => apiRequest('genres.php'));
    const saveGenre = wrap(async (genre) => apiRequest('genres.php', {
        method: genre.id ? 'PUT' : 'POST', json: genre, csrf: true
    }));
    const removeGenre = wrap(async (id) => apiRequest('genres.php', {
        method: 'DELETE', json: { id }, csrf: true
    }));
    const listActors = wrap(async (q = '') => apiRequest(`actors.php?q=${encodeURIComponent(q)}`));
    const getActorDetails = wrap(async (id) => apiRequest(`actors.php?id=${encodeURIComponent(id)}`));
    const saveActor = wrap(async (actor) => {
        const form = new FormData();
        if (actor.id) {
            form.set('_method', 'PUT');
        } else {
            form.delete('_method');
        }
        Object.entries(actor).forEach(([key, value]) => {
            if (value !== undefined && value !== null && key !== 'photo') form.set(key, String(value));
        });
        if (actor.photo) form.set('photo', actor.photo);
        return apiRequest('actors.php', { method: 'POST', form, csrf: true });
    });
    const removeActor = wrap(async (id) => apiRequest('actors.php', {
        method: 'DELETE', json: { id }, csrf: true
    }));
    const saveThumbnails = wrap(async (movieId, files) => {
        const form = new FormData();
        form.set('movie_id', String(movieId));
        Array.from(files).forEach((file, index) => form.set(`thumbnails[${index}]`, file));
        return apiRequest('movie_images.php', { method: 'POST', form, csrf: true });
    });
    const removeThumbnail = wrap(async (id) => apiRequest('movie_images.php', {
        method: 'DELETE', json: { id }, csrf: true
    }));

    /* ------------------------------ profile ----------------------------- */
    const getProfile = wrap(async () => apiRequest('profile.php'));
    const updateProfile = wrap(async (payload) => apiRequest('profile.php', {
        method: 'PUT', json: payload, csrf: true
    }));
    const uploadPhoto = wrap(async (file) => {
        const form = new FormData();
        form.set('photo', file);
        const result = await apiRequest('profile_photo.php', { method: 'POST', form, csrf: true });
        await refreshSession();
        return result;
    });
    const changePassword = wrap(async (payload) => apiRequest('password.php', {
        method: 'POST', json: payload, csrf: true
    }));
    const savePreferences = wrap(async (favouriteGenres) => apiRequest('preferences.php', {
        method: 'PUT', json: { favouriteGenres }, csrf: true
    }));

    /* ------------------------- watchlist / activity ---------------------- */
    const addToWatchlist = wrap(async (movieId) => {
        const result = await apiRequest('watchlist.php', { method: 'POST', json: { movieId }, csrf: true });
        if (result.success !== false) await refreshWatchlist();
        return result;
    });
    const removeFromWatchlist = wrap(async (movieId) => {
        const result = await apiRequest('watchlist.php', { method: 'DELETE', json: { movieId }, csrf: true });
        if (result.success !== false) await refreshWatchlist();
        return result;
    });
    const filteredWatchlist = wrap(async (params = {}) => apiRequest(
        `watchlist.php?${new URLSearchParams(Object.entries(params).filter(([, value]) => value && value !== 'All'))}`
    ));
    const recordView = wrap(async (movieId, simulatedDurationSeconds = 0, completed = false) => apiRequest('viewing.php', {
        method: 'POST',
        json: { movieId, simulatedDurationSeconds, completed, device: 'browser' },
        csrf: true
    }));
    const viewingHistory = wrap(async () => apiRequest('viewing.php'));
    const recommendations = wrap(async () => apiRequest('recommendations.php'));
    const generateRecommendations = wrap(async () => apiRequest('recommendations.php', {
        method: 'POST', json: {}, csrf: true
    }));
    const adminRecommendationRuns = wrap(async () => apiRequest('recommendations.php?scope=admin'));

    /* ----------------------- subscriptions / billing -------------------- */
    const listPlans = wrap(async (all = false) => apiRequest(`subscription_plans.php${all ? '?scope=all' : ''}`));
    const savePlan = wrap(async (plan) => apiRequest('subscription_plans.php', {
        method: plan.id ? 'PUT' : 'POST', json: plan, csrf: true
    }));
    const archivePlan = wrap(async (id) => apiRequest('subscription_plans.php', {
        method: 'DELETE', json: { id }, csrf: true
    }));
    const subscriptions = wrap(async () => apiRequest('subscriptions.php'));
    const changeSubscription = wrap(async (payload) => apiRequest('subscriptions.php', {
        method: 'POST', json: payload, csrf: true
    }));
    const processPayment = wrap(async (payload) => apiRequest('payment.php', {
        method: 'POST', json: payload, csrf: true
    }));
    const billing = wrap(async (params = {}) => apiRequest(
        `billing.php?${new URLSearchParams(Object.entries(params).filter(([, value]) => value && value !== 'All'))}`
    ));

    /* --------------------------- admin / reports ------------------------- */
    const analytics = wrap(async () => apiRequest('analytics.php'));
    const adminUsers = wrap(async () => apiRequest('admin_users.php'));
    const updateUser = wrap(async (payload) => apiRequest('admin_users.php', {
        method: 'PUT', json: payload, csrf: true
    }));
    const auditTrail = wrap(async (params = {}) => apiRequest(
        `audit.php?${new URLSearchParams(Object.entries(params).filter(([, value]) => value))}`
    ));

    const featuredMovies = useMemo(() => movies.filter((movie) => movie.isFeatured), [movies]);
    const movieStats = useMemo(() => ({
        total: movies.length,
        averageRating: movies.length
            ? movies.reduce((sum, movie) => sum + Number(movie.rating), 0) / movies.length
            : 0
    }), [movies]);
    const watchlistIds = useMemo(() => watchlist.map((movie) => Number(movie.id)), [watchlist]);
    const isLoggedIn = Boolean(currentUser);
    const isAdmin = currentUser?.role === 'admin';

    return (
        <DataContext.Provider value={{
            movies, moviesLoading, moviesError, refreshMovies, featuredMovies, movieStats,
            catalog, getMovie,
            currentUser, authLoading, sessionError, isLoggedIn, isAdmin,
            login, register, logout, refreshSession,
            saveMovie, archiveMovie, restoreMovie, setMovieStatus, adminMovies,
            addMovie: (form) => saveMovie({ form }),
            updateMovie: (id, form) => saveMovie({ id, form }),
            deleteMovie: archiveMovie,
            listGenres, saveGenre, removeGenre,
            listActors, getActorDetails, saveActor, removeActor, saveThumbnails, removeThumbnail,
            getProfile, updateProfile, uploadPhoto, changePassword, savePreferences,
            watchlist, watchlistError, watchlistIds, refreshWatchlist, addToWatchlist, removeFromWatchlist, filteredWatchlist,
            recordView, viewingHistory, recommendations, generateRecommendations, adminRecommendationRuns,
            listPlans, savePlan, archivePlan, subscriptions, changeSubscription, processPayment, billing,
            analytics, adminUsers, updateUser, auditTrail,
            apiRequest,
        }}>
            {children}
        </DataContext.Provider>
    );
};

export const useData = () => useContext(DataContext);
