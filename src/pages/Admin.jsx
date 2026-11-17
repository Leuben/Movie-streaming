import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Alert, Box, Button, Dialog, DialogActions, DialogContent,
    DialogContentText, DialogTitle, Typography
} from '@mui/material';
import MovieForm from '../components/MovieForm';
import { useData } from '../context/DataContent';

export default function Admin() {
    const { movies, moviesLoading, moviesError, refreshMovies, isAdmin, isLoggedIn, deleteMovie } = useData();
    const [editing, setEditing] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [actionError, setActionError] = useState('');
    const [actionMessage, setActionMessage] = useState('');

    const confirmDelete = async () => {
        if (!deleteTarget || deleting) return;
        setDeleting(true);
        setActionError('');
        const result = await deleteMovie(deleteTarget.id);
        if (!result.success) {
            setActionError(result.error || 'Unable to delete this movie.');
        } else {
            setActionMessage('Movie removed from MariaDB and stored files deleted.');
            if (editing?.id === deleteTarget.id) setEditing(null);
        }
        setDeleteTarget(null);
        setDeleting(false);
    };

    if (!isLoggedIn || !isAdmin) {
        return (
            <Box sx={styles.card}>
                <h1>Administrator access required</h1>
                <p>Only an authorized RwandaFlix admin can manage movies.</p>
                <Link to="/login">Login</Link>
            </Box>
        );
    }

    return (
        <Box sx={styles.page}>
            <Typography variant="h4" component="h1" fontWeight={800} gutterBottom>
                RwandaFlix Admin Panel
            </Typography>
            <Typography sx={{ color: 'var(--muted)', marginBottom: 3 }}>
                Upload movies and posters, manage YouTube trailers, and edit the live movie library.
            </Typography>
            {actionError && <Alert severity="error" sx={{ mb: 2 }}>{actionError}</Alert>}
            {actionMessage && <Alert severity="success" sx={{ mb: 2 }} onClose={() => setActionMessage('')}>
                {actionMessage}
            </Alert>}
            {moviesError && <Alert severity="warning" sx={{ mb: 2 }}>{moviesError}</Alert>}

            <Box sx={styles.grid}>
                <Box sx={styles.card}>
                    <Typography variant="h6" mb={2}>
                        {editing ? `Edit movie #${editing.id}` : 'Add New Movie'}
                    </Typography>
                    <MovieForm
                        key={editing?.id ?? 'new'}
                        movie={editing}
                        onSaved={() => {
                            setActionError('');
                            if (editing) setEditing(null);
                        }}
                        onCancel={() => setEditing(null)}
                    />
                </Box>

                <Box sx={styles.card}>
                    <Box display="flex" justifyContent="space-between" alignItems="center" mb={2}>
                        <Typography variant="h6">Current Movies ({movies.length})</Typography>
                        <Button variant="outlined" size="small" onClick={refreshMovies}>Refresh</Button>
                    </Box>
                    {moviesLoading && <Typography>Loading movies...</Typography>}
                    {!moviesLoading && movies.length === 0 && (
                        <Typography>No movies in MariaDB yet. Upload your first movie on the left.</Typography>
                    )}
                    <Box component="ul" sx={styles.movieList}>
                        {movies.map((movie) => (
                            <Box component="li" key={movie.id} sx={styles.movieItem}>
                                <img src={movie.poster} alt="" style={styles.poster} />
                                <Box flex={1} minWidth={0}>
                                    <Typography fontWeight={700}>{movie.title}</Typography>
                                    <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                                        {movie.genre} • ⭐ {Number(movie.rating).toFixed(1)}
                                        {movie.isFeatured ? ' • Featured' : ''}
                                    </Typography>
                                    <Box display="flex" gap={1} mt={1} flexWrap="wrap">
                                        <a href={movie.video} target="_blank" rel="noopener noreferrer">Watch movie</a>
                                        {movie.trailerUrl && (
                                            <a href={movie.trailerUrl} target="_blank" rel="noopener noreferrer">YouTube trailer</a>
                                        )}
                                    </Box>
                                </Box>
                                <Box display="flex" gap={1} flexWrap="wrap">
                                    <Button variant="outlined" size="small" onClick={() => {
                                        setEditing(movie); setActionError('');
                                        window.scrollTo?.({ top: 0, behavior: 'smooth' });
                                    }}>Edit</Button>
                                    <Button variant="outlined" size="small" color="error"
                                        onClick={() => setDeleteTarget(movie)}>Delete</Button>
                                </Box>
                            </Box>
                        ))}
                    </Box>
                </Box>
            </Box>

            <Dialog open={Boolean(deleteTarget)} onClose={() => !deleting && setDeleteTarget(null)}>
                <DialogTitle>Delete movie permanently?</DialogTitle>
                <DialogContent>
                    <DialogContentText>
                        This deletes “{deleteTarget?.title}” from MariaDB and removes its uploaded
                        poster and video files. This action cannot be undone.
                    </DialogContentText>
                </DialogContent>
                <DialogActions>
                    <Button disabled={deleting} onClick={() => setDeleteTarget(null)}>Cancel</Button>
                    <Button disabled={deleting} onClick={confirmDelete} color="error" variant="contained">
                        {deleting ? 'Deleting...' : 'Delete permanently'}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

const styles = {
    page: { padding: '24px' },
    grid: { display: 'grid', gridTemplateColumns: { xs: '1fr', lg: 'minmax(0,1fr) minmax(0,1fr)' }, gap: 3 },
    card: { background: 'var(--surface)', border: '1px solid var(--border)',
        borderRadius: '14px', boxShadow: 'var(--shadow)', p: 2.5 },
    movieList: { listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: 1 },
    movieItem: { display: 'flex', gap: 1.5, alignItems: 'center', flexWrap: 'wrap',
        borderBottom: '1px solid var(--border)', padding: '12px 0' },
    poster: { width: 58, height: 82, objectFit: 'cover', borderRadius: 6 }
};
