import { useEffect, useState } from 'react';
import {
    Alert, Avatar, Box, Button, Chip, CircularProgress,
    Dialog, DialogActions, DialogContent, DialogTitle,
    Pagination, TextField, Typography, Divider
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import { validateRequired } from '../utils/validation';

export default function Genres() {
    const {
        listGenres, catalog, saveGenre, removeGenre, isAdmin
    } = useData();

    const { notify } = useNotifications();

    const [genres, setGenres] = useState([]);
    const [target, setTarget] = useState(null);
    const [form, setForm] = useState({ name: '', description: '' });
    const [error, setError] = useState('');

    const [selectedGenre, setSelectedGenre] = useState(null);
    const [genreMovies, setGenreMovies] = useState([]);
    const [moviesLoading, setMoviesLoading] = useState(false);
    const [moviesError, setMoviesError] = useState('');
    const [moviePage, setMoviePage] = useState(1);
    const [moviePages, setMoviePages] = useState(1);
    const [movieTotal, setMovieTotal] = useState(0);

    const load = () => listGenres().then((data) => {
        if (data.genres) setGenres(data.genres);
        else setError(data.error || 'Could not load genres');
    });

    useEffect(() => {
        load();
        // eslint-disable-next-line
    }, []);

    const loadGenreMovies = async (genre, page = 1) => {
        setMoviesLoading(true);
        setMoviesError('');

        try {
            const data = await catalog({
                genre: genre.name,
                page,
                limit: 48,
                sort: 'title',
                ...(isAdmin ? { scope: 'all' } : {})
            });

            if (!data.success || !Array.isArray(data.movies)) {
                setMoviesError(data.error || 'Could not load movies for this genre.');
                setGenreMovies([]);
                return;
            }

            setGenreMovies(data.movies);
            setMovieTotal(data.total || 0);
            setMoviePages(Math.max(1, data.pages || 1));
            setMoviePage(data.page || page);
        } catch (err) {
            setMoviesError(err.message || 'Could not load genre movies.');
        } finally {
            setMoviesLoading(false);
        }
    };

    const openGenreMovies = (genre) => {
        setSelectedGenre(genre);
        setGenreMovies([]);
        setMoviePage(1);
        setMoviePages(1);
        setMovieTotal(0);
        loadGenreMovies(genre, 1);
    };

    const changeMoviePage = (_, page) => {
        if (selectedGenre) {
            loadGenreMovies(selectedGenre, page);
        }
    };

    const openCreate = () => {
        setTarget({});
        setForm({ name: '', description: '' });
        setError('');
    };

    const openEdit = (genre) => {
        setTarget(genre);
        setForm({
            name: genre.name,
            description: genre.description || ''
        });
        setError('');
    };

    const submit = async () => {
        if (!validateRequired(form.name, 80)) {
            setError('Enter a genre name.');
            return;
        }

        const result = await saveGenre({ ...form, id: target.id });

        if (!result.success) {
            setError(result.error);
            return;
        }

        setTarget(null);
        notify(result.genre ? 'Genre created' : 'Genre updated');
        load();
    };

    const remove = async () => {
        const result = await removeGenre(target.id);
        setTarget(null);

        notify(
            result.success ? 'Genre deleted' : result.error,
            result.success ? 'success' : 'error'
        );

        load();
    };

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{
                display: 'flex',
                justifyContent: 'space-between',
                alignItems: 'center',
                mb: 3,
                gap: 2,
                flexWrap: 'wrap'
            }}>
                <Box>
                    <Typography variant="h4" component="h1" fontWeight={800}>
                        Genres
                    </Typography>

                    <Typography sx={{ color: 'var(--muted)' }}>
                        Browse the catalogue by genre
                        {isAdmin ? ' and manage the database list' : ''}.
                    </Typography>
                </Box>

                {isAdmin && (
                    <Button variant="contained" onClick={openCreate}>
                        Add genre
                    </Button>
                )}
            </Box>

            {error && !target && (
                <Alert severity="error" sx={{ mb: 2 }}>
                    {error}
                </Alert>
            )}

            <Box sx={{
                display: 'grid',
                gridTemplateColumns: 'repeat(auto-fill, minmax(190px, 1fr))',
                gap: 2
            }}>
                {genres.map((genre) => (
                    <Box
                        key={genre.id}
                        sx={{
                            p: 2,
                            borderRadius: 3,
                            background: 'var(--surface)',
                            border: '1px solid var(--border)',
                            display: 'flex',
                            flexDirection: 'column',
                            transition: 'transform 0.2s ease',
                            '&:hover': {
                                transform: 'translateY(-3px)'
                            }
                        }}
                    >
                        <Typography fontWeight={700} variant="h6">
                            {genre.name}
                        </Typography>

                        <Typography
                            variant="body2"
                            sx={{
                                color: 'var(--muted)',
                                my: 1,
                                minHeight: 38
                            }}
                        >
                            {genre.description || 'Explore movies in this genre.'}
                        </Typography>

                        <Chip
                            size="small"
                            label={`${genre.movie_count} movie(s)`}
                            sx={{ alignSelf: 'flex-start', mb: 1.5 }}
                        />

                        <Button
                            variant="contained"
                            size="small"
                            fullWidth
                            onClick={() => openGenreMovies(genre)}
                        >
                            View Movies
                        </Button>

                        {isAdmin && (
                            <Box sx={{
                                mt: 1,
                                display: 'flex',
                                gap: 1
                            }}>
                                <Button
                                    size="small"
                                    fullWidth
                                    onClick={() => openEdit(genre)}
                                >
                                    Edit
                                </Button>

                                <Button
                                    size="small"
                                    color="error"
                                    fullWidth
                                    onClick={() => setTarget({
                                        ...genre,
                                        delete: true
                                    })}
                                >
                                    Delete
                                </Button>
                            </Box>
                        )}
                    </Box>
                ))}
            </Box>

            {/* Movies belonging to the selected genre */}
            <Dialog
                open={Boolean(selectedGenre)}
                onClose={() => setSelectedGenre(null)}
                fullWidth
                maxWidth="xl"
                scroll="paper"
                sx={{
                    '& .MuiDialog-paper': {
                        minHeight: '85vh',
                        maxHeight: '95vh',
                        borderRadius: { xs: 0, md: 3 }
                    }
                }}
            >
                <DialogTitle sx={{
                    borderBottom: '1px solid var(--border)',
                    display: 'flex',
                    justifyContent: 'space-between',
                    alignItems: 'center',
                    gap: 2,
                    flexWrap: 'wrap'
                }}>
                    <Box>
                        <Typography variant="h5" fontWeight={800}>
                            {selectedGenre?.name} Movies
                        </Typography>

                        <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                            Movies available in this genre
                        </Typography>
                    </Box>

                    <Chip label={`${movieTotal} movie(s)`} color="primary" />
                </DialogTitle>

                <DialogContent dividers sx={{ p: { xs: 2, md: 3 } }}>
                    {moviesLoading && (
                        <Box sx={{
                            display: 'flex',
                            justifyContent: 'center',
                            py: 8
                        }}>
                            <CircularProgress />
                        </Box>
                    )}

                    {moviesError && (
                        <Alert severity="error" sx={{ mb: 2 }}>
                            {moviesError}
                        </Alert>
                    )}

                    {!moviesLoading && !moviesError && genreMovies.length === 0 && (
                        <Alert severity="info">
                            No movies are currently available in this genre.
                        </Alert>
                    )}

                    {!moviesLoading && genreMovies.length > 0 && (
                        <Box sx={{
                            display: 'grid',
                            gridTemplateColumns: {
                                xs: 'repeat(2, minmax(0, 1fr))',
                                sm: 'repeat(3, minmax(0, 1fr))',
                                md: 'repeat(4, minmax(0, 1fr))',
                                lg: 'repeat(5, minmax(0, 1fr))'
                            },
                            gap: 2
                        }}>
                            {genreMovies.map((movie) => (
                                <Box
                                    key={movie.id}
                                    sx={{
                                        overflow: 'hidden',
                                        border: '1px solid var(--border)',
                                        borderRadius: 2,
                                        background: 'var(--surface)',
                                        minWidth: 0
                                    }}
                                >
                                    {movie.poster ? (
                                        <Box
                                            component="img"
                                            src={movie.poster}
                                            alt={movie.title}
                                            loading="lazy"
                                            sx={{
                                                width: '100%',
                                                height: { xs: 155, sm: 210 },
                                                objectFit: 'cover',
                                                display: 'block'
                                            }}
                                        />
                                    ) : (
                                        <Box sx={{
                                            height: 190,
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'center',
                                            bgcolor: 'action.hover'
                                        }}>
                                            <Typography variant="caption">
                                                No poster
                                            </Typography>
                                        </Box>
                                    )}

                                    <Box sx={{ p: 1.5 }}>
                                        <Typography
                                            fontWeight={700}
                                            sx={{
                                                overflowWrap: 'anywhere',
                                                mb: 0.5
                                            }}
                                        >
                                            {movie.title}
                                        </Typography>

                                        {movie.releaseDate && (
                                            <Typography
                                                variant="caption"
                                                display="block"
                                                sx={{ color: 'var(--muted)' }}
                                            >
                                                {String(movie.releaseDate).slice(0, 4)}
                                            </Typography>
                                        )}

                                        {movie.rating != null && (
                                            <Typography
                                                variant="body2"
                                                sx={{ mt: 0.5 }}
                                            >
                                                ★ {Number(movie.rating).toFixed(1)}/10
                                            </Typography>
                                        )}

                                        {movie.runtimeMinutes != null && (
                                            <Typography
                                                variant="caption"
                                                display="block"
                                                sx={{ color: 'var(--muted)' }}
                                            >
                                                {movie.runtimeMinutes} minutes
                                            </Typography>
                                        )}

                                        {movie.description && (
                                            <Typography
                                                variant="body2"
                                                sx={{
                                                    color: 'var(--muted)',
                                                    mt: 1,
                                                    display: '-webkit-box',
                                                    WebkitLineClamp: 3,
                                                    WebkitBoxOrient: 'vertical',
                                                    overflow: 'hidden'
                                                }}
                                            >
                                                {movie.description}
                                            </Typography>
                                        )}
                                    </Box>
                                </Box>
                            ))}
                        </Box>
                    )}

                    {!moviesLoading && moviePages > 1 && (
                        <Box sx={{
                            display: 'flex',
                            justifyContent: 'center',
                            mt: 4,
                            pb: 2
                        }}>
                            <Pagination
                                count={moviePages}
                                page={moviePage}
                                onChange={changeMoviePage}
                                color="primary"
                                size="large"
                            />
                        </Box>
                    )}
                </DialogContent>

                <DialogActions sx={{ p: 2 }}>
                    <Button onClick={() => setSelectedGenre(null)}>
                        Close
                    </Button>
                </DialogActions>
            </Dialog>

            {/* Create / edit genre */}
            <Dialog
                open={Boolean(target) && !target.delete}
                onClose={() => setTarget(null)}
                fullWidth
                maxWidth="sm"
            >
                <DialogTitle>
                    {target?.id ? 'Edit genre' : 'Create genre'}
                </DialogTitle>

                <DialogContent sx={{
                    display: 'flex',
                    flexDirection: 'column',
                    gap: 2,
                    pt: '16px !important'
                }}>
                    {error && <Alert severity="error">{error}</Alert>}

                    <TextField
                        label="Name"
                        value={form.name}
                        fullWidth
                        onChange={(e) => setForm({
                            ...form,
                            name: e.target.value
                        })}
                    />

                    <TextField
                        label="Description"
                        value={form.description}
                        fullWidth
                        multiline
                        minRows={2}
                        onChange={(e) => setForm({
                            ...form,
                            description: e.target.value
                        })}
                    />
                </DialogContent>

                <DialogActions>
                    <Button onClick={() => setTarget(null)}>
                        Cancel
                    </Button>
                    <Button variant="contained" onClick={submit}>
                        Save
                    </Button>
                </DialogActions>
            </Dialog>

            {/* Delete genre */}
            <Dialog
                open={Boolean(target?.delete)}
                onClose={() => setTarget(null)}
            >
                <DialogTitle>Delete genre?</DialogTitle>

                <DialogContent>
                    Delete “{target?.name}”? Genres used by movies cannot be deleted.
                </DialogContent>

                <DialogActions>
                    <Button onClick={() => setTarget(null)}>
                        Cancel
                    </Button>
                    <Button
                        color="error"
                        variant="contained"
                        onClick={remove}
                    >
                        Delete
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}
