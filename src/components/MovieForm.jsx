import { useEffect, useState } from 'react';
import {
    Alert, Box, Button, Checkbox, FormControlLabel, LinearProgress,
    MenuItem, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';

const genres = [
    'Action', 'Drama', 'Sci-Fi', 'Comedy', 'Thriller',
    'Documentary', 'Romance', 'Horror', 'Animation', 'Other'
];

export default function MovieForm({ movie = null, onSaved, onCancel }) {
    const { addMovie, updateMovie } = useData();
    const [title, setTitle] = useState('');
    const [genre, setGenre] = useState('Action');
    const [description, setDescription] = useState('');
    const [rating, setRating] = useState('8.0');
    const [trailerUrl, setTrailerUrl] = useState('');
    const [isFeatured, setIsFeatured] = useState(false);
    const [posterFile, setPosterFile] = useState(null);
    const [movieFile, setMovieFile] = useState(null);
    const [posterPreview, setPosterPreview] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');

    useEffect(() => {
        setTitle(movie?.title ?? '');
        setGenre(movie?.genre ?? 'Action');
        setDescription(movie?.description ?? '');
        setRating(String(movie?.rating ?? 8));
        setTrailerUrl(movie?.trailerUrl ?? '');
        setIsFeatured(Boolean(movie?.isFeatured));
        setPosterFile(null);
        setMovieFile(null);
        setError('');
        setMessage('');
    }, [movie]);

    useEffect(() => {
        if (!posterFile) {
            setPosterPreview('');
            return;
        }
        const url = URL.createObjectURL(posterFile);
        setPosterPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [posterFile]);

    const handleSubmit = async (event) => {
        event.preventDefault();
        if (busy) return;
        setError('');
        setMessage('');

        const score = Number(rating);
        if (!title.trim() || !description.trim() || !Number.isFinite(score)
            || score < 0 || score > 10) {
            setError('Enter a title, description, and rating from 0 to 10.');
            return;
        }
        if (!movie && (!posterFile || !movieFile)) {
            setError('A poster and a movie video are required for new movies.');
            return;
        }
        if (posterFile && (posterFile.size > 5 * 1024 * 1024
            || !['image/jpeg', 'image/png', 'image/webp'].includes(posterFile.type))) {
            setError('Poster must be a JPG, PNG, or WebP image under 5 MB.');
            return;
        }
        if (movieFile && (movieFile.size > 1024 * 1024 * 1024
            || !['video/mp4', 'video/webm'].includes(movieFile.type))) {
            setError('Movie must be an MP4 or WebM video no larger than 1 GB.');
            return;
        }

        const formData = new FormData();
        formData.set('title', title.trim());
        formData.set('genre', genre);
        formData.set('description', description.trim());
        formData.set('rating', String(score));
        formData.set('trailerUrl', trailerUrl.trim());
        formData.set('isFeatured', isFeatured ? '1' : '0');
        if (posterFile) formData.set('poster', posterFile);
        if (movieFile) formData.set('movie', movieFile);

        const formElement = event.currentTarget;
        setBusy(true);
        try {
            const result = movie
                ? await updateMovie(movie.id, formData)
                : await addMovie(formData);
            if (!result.success) {
                setError(result.error || 'Could not save movie.');
                return;
            }
            setMessage((movie ? 'Movie updated.' : 'Movie uploaded.') + (result.warning || ''));
            if (!movie) {
                setTitle('');
                setDescription('');
                setGenre('Action');
                setRating('8.0');
                setTrailerUrl('');
                setIsFeatured(false);
                setPosterFile(null);
                setMovieFile(null);
                // Clear native file input values too.
                if (formElement?.reset) formElement.reset();
            }
            onSaved?.(result.movie);
        } catch (err) {
            setError(err.message || 'Upload failed.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <Box component="form" onSubmit={handleSubmit} sx={styles.form}>
            <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                {movie ? 'Update details; upload replacement files only if needed.'
                    : 'Add a movie to MariaDB. Video and poster files are saved privately on the server.'}
            </Typography>
            <TextField label="Movie title" required fullWidth value={title}
                inputProps={{ maxLength: 200 }} onChange={(e) => setTitle(e.target.value)} />
            <TextField label="Genre" select required fullWidth value={genre}
                onChange={(e) => setGenre(e.target.value)}>
                {genres.map((item) => <MenuItem key={item} value={item}>{item}</MenuItem>)}
            </TextField>
            <TextField label="Description" required multiline minRows={4} fullWidth
                value={description} onChange={(e) => setDescription(e.target.value)}
                inputProps={{ maxLength: 10000 }} />
            <TextField label="Rating (0–10)" type="number" required fullWidth
                value={rating} onChange={(e) => setRating(e.target.value)}
                inputProps={{ min: 0, max: 10, step: 0.1 }} />
            <TextField label="YouTube trailer link (optional)" type="url" fullWidth
                placeholder="https://www.youtube.com/watch?v=..."
                value={trailerUrl} onChange={(e) => setTrailerUrl(e.target.value)}
                helperText="YouTube watch, share, Shorts, and embed URLs are accepted." />
            <FormControlLabel control={<Checkbox checked={isFeatured}
                onChange={(e) => setIsFeatured(e.target.checked)} />}
                label="Featured on Home page" />

            <Box sx={styles.uploadBox}>
                <Typography variant="subtitle2">Poster image {movie ? '(optional replacement)' : '(required)'}</Typography>
                <input type="file" accept="image/jpeg,image/png,image/webp"
                    onChange={(e) => setPosterFile(e.target.files?.[0] ?? null)} />
                {(posterPreview || movie?.poster) && (
                    <img src={posterPreview || movie.poster} alt="Movie poster preview"
                        style={styles.poster} />
                )}
            </Box>
            <Box sx={styles.uploadBox}>
                <Typography variant="subtitle2">Movie video {movie ? '(optional replacement)' : '(required)'}</Typography>
                <input type="file" accept="video/mp4,video/webm"
                    onChange={(e) => setMovieFile(e.target.files?.[0] ?? null)} />
                <Typography variant="caption" sx={{ color: 'var(--muted)' }}>
                    MP4 (H.264/AAC recommended) or WebM, up to 1 GB.
                    {movieFile ? ` Selected: ${movieFile.name}` : ''}
                </Typography>
                {movie?.video && !movieFile && (
                    <a href={movie.video} target="_blank" rel="noopener noreferrer">
                        View currently uploaded video
                    </a>
                )}
            </Box>
            {busy && <Box><LinearProgress /><Typography variant="caption">Uploading. Keep this page open...</Typography></Box>}
            {error && <Alert severity="error">{error}</Alert>}
            {message && <Alert severity="success">{message}</Alert>}
            <Box display="flex" gap={2} flexWrap="wrap">
                <Button type="submit" variant="contained" disabled={busy}>
                    {busy ? 'Saving...' : movie ? 'Save changes' : 'Upload movie'}
                </Button>
                {movie && <Button type="button" onClick={onCancel} disabled={busy}>Cancel edit</Button>}
            </Box>
        </Box>
    );
}

const styles = {
    form: {
        display: 'flex', flexDirection: 'column', gap: 2.25,
        backgroundColor: 'var(--surface)', padding: '24px', borderRadius: '20px',
        border: '1px solid var(--border)', boxShadow: 'var(--shadow)'
    },
    uploadBox: {
        display: 'flex', flexDirection: 'column', alignItems: 'flex-start',
        gap: 1, border: '1px dashed var(--border)', padding: 2, borderRadius: 2
    },
    poster: { width: 112, height: 160, objectFit: 'cover', borderRadius: 8 }
};
