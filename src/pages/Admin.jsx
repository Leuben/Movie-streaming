import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Button, Chip, Dialog, DialogActions, DialogContent,
    DialogTitle, MenuItem, TextField, Typography
} from '@mui/material';
import MovieForm from '../components/MovieForm';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';

export default function Admin() {
    const {
        adminMovies, refreshMovies, archiveMovie, restoreMovie, setMovieStatus,
        isAdmin, isLoggedIn
    } = useData();
    const { notify } = useNotifications();

    const [movies, setMovies] = useState([]);
    const [loading, setLoading] = useState(true);
    const [editing, setEditing] = useState(null);
    const [target, setTarget] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const load = async () => {
        const result = await adminMovies();
        if (result.movies) setMovies(result.movies);
        else setError(result.error || 'Unable to load movies');
        setLoading(false);
    };

    useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

    const softArchive = async () => {
        if (!target || busy) return;
        setBusy(true);
        const result = await archiveMovie(target.id);
        setBusy(false);
        setTarget(null);
        notify(result.success ? 'Movie archived (row and files preserved)' : result.error,
            result.success ? 'success' : 'error');
        if (result.success) { await load(); await refreshMovies(); }
    };

    const restore = async (movie) => {
        const result = await restoreMovie(movie.id);
        notify(result.success ? 'Movie restored' : result.error, result.success ? 'success' : 'error');
        if (result.success) { await load(); await refreshMovies(); }
    };

    const changeStatus = async (movie, field, value) => {
        const payload = {
            publicationStatus: movie.publicationStatus,
            availability: movie.availability
        };
        payload[field] = value;
        const result = await setMovieStatus(movie.id, payload.publicationStatus, payload.availability);
        notify(result.success ? 'Status updated' : result.error, result.success ? 'success' : 'error');
        if (result.success) { await load(); await refreshMovies(); }
    };

    if (isLoggedIn && !isAdmin) {
        return <Alert severity="error" sx={{ m: 3 }}>Administrator access required.</Alert>;
    }
    if (!isLoggedIn) {
        return <Alert severity="warning" sx={{ m: 3 }}>
            Please <Link to="/login">sign in</Link> as an administrator.
        </Alert>;
    }

    return (
        <Box sx={styles.page}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 2, flexWrap: 'wrap', mb: 1 }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Admin Panel</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Uploads are validated and streamed through PHP into private storage; records live in MySQL.
                        Deletion is a soft archive — nothing is destroyed.
                    </Typography>
                </div>
                <Button variant="outlined" onClick={load}>Refresh</Button>
            </Box>
            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

            <Box sx={styles.grid}>
                <Box sx={styles.card}>
                    <Typography variant="h6" mb={2}>
                        {editing ? `Edit: ${editing.title}` : 'Add New Movie'}
                    </Typography>
                    <MovieForm
                        key={editing?.id ?? 'new'}
                        movie={editing}
                        onSaved={() => { setEditing(null); load(); }}
                        onCancel={() => setEditing(null)}
                    />
                </Box>

                <Box sx={styles.card}>
                    <Typography variant="h6" mb={2}>All movies ({movies.length})</Typography>
                    {loading && <Typography>Loading movies...</Typography>}
                    {!loading && movies.length === 0 && (
                        <Typography>No movies yet. Upload the first one on the left.</Typography>
                    )}
                    <Box component="ul" sx={styles.movieList}>
                        {movies.map((movie) => (
                            <Box component="li" key={movie.id} sx={styles.movieItem}>
                                <img src={movie.poster} alt="" style={styles.poster} />
                                <Box flex={1} minWidth={0}>
                                    <Typography fontWeight={700}>{movie.title}</Typography>
                                    <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                                        {movie.genre} • ★ {Number(movie.rating).toFixed(1)}
                                        {' • '}{movie.viewCount} views • {movie.watchlistCount} saves
                                    </Typography>
                                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 1 }}>
                                        <Chip size="small" label={movie.publicationStatus}
                                            color={movie.publicationStatus === 'published' ? 'success' : 'default'} />
                                        <Chip size="small" label={movie.availability} />
                                    </Box>
                                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mt: 1 }}>
                                        <TextField select size="small" label="Publication"
                                            value={movie.publicationStatus} sx={{ minWidth: 130 }}
                                            onChange={(e) => changeStatus(movie, 'publicationStatus', e.target.value)}>
                                            <MenuItem value="published">Published</MenuItem>
                                            <MenuItem value="draft">Draft</MenuItem>
                                            <MenuItem value="archived">Archived</MenuItem>
                                        </TextField>
                                        <TextField select size="small" label="Availability"
                                            value={movie.availability} sx={{ minWidth: 130 }}
                                            onChange={(e) => changeStatus(movie, 'availability', e.target.value)}>
                                            <MenuItem value="available">Available</MenuItem>
                                            <MenuItem value="unavailable">Unavailable</MenuItem>
                                        </TextField>
                                    </Box>
                                </Box>
                                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1 }}>
                                    <Button size="small" variant="outlined" onClick={() => {
                                        setEditing(movie);
                                        window.scrollTo?.({ top: 0, behavior: 'smooth' });
                                    }}>Edit</Button>
                                    {movie.publicationStatus === 'archived' ? (
                                        <Button size="small" variant="outlined" color="success"
                                            onClick={() => restore(movie)}>Restore</Button>
                                    ) : (
                                        <Button size="small" variant="outlined" color="error"
                                            onClick={() => setTarget(movie)}>Archive</Button>
                                    )}
                                </Box>
                            </Box>
                        ))}
                    </Box>
                </Box>
            </Box>

            <Dialog open={Boolean(target)} onClose={() => !busy && setTarget(null)}>
                <DialogTitle>Archive “{target?.title}”?</DialogTitle>
                <DialogContent>
                    This hides the movie from the public catalogue. The database row, uploaded poster,
                    video and viewing history are preserved and can be restored later.
                </DialogContent>
                <DialogActions>
                    <Button disabled={busy} onClick={() => setTarget(null)}>Cancel</Button>
                    <Button disabled={busy} color="error" variant="contained" onClick={softArchive}>
                        {busy ? 'Archiving...' : 'Archive movie'}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

const styles = {
    page: { p: 3 },
    grid: {
        display: 'grid',
        gridTemplateColumns: { xs: '1fr', lg: 'minmax(0, 1fr) minmax(0, 1fr)' },
        gap: 3
    },
    card: {
        background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '20px', boxShadow: 'var(--shadow)', p: 2.5, minWidth: 0
    },
    movieList: {
        listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: 1
    },
    movieItem: {
        display: 'flex', gap: 1.5, alignItems: 'flex-start', flexWrap: 'wrap',
        borderBottom: '1px solid var(--border)', padding: '12px 0'
    },
    poster: { width: 58, height: 82, objectFit: 'cover', borderRadius: 6 }
};
