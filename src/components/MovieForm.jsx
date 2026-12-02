import { useEffect, useState } from 'react';
import {
    Alert, Box, Button, Checkbox, FormControlLabel, LinearProgress,
    MenuItem, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import {
    validateRequired, validateRating, validateFile, validateVideo, validateYoutubeUrl
} from '../utils/validation';

export default function MovieForm({ movie = null, onSaved, onCancel }) {
    const { saveMovie, listGenres, listActors, saveThumbnails } = useData();
    const { notify } = useNotifications();

    const [genres, setGenres] = useState([]);
    const [actors, setActors] = useState([]);
    const [cast, setCast] = useState([]);
    const [form, setForm] = useState({
        title: '', genre: 'Action', description: '', rating: '8.0',
        releaseDate: '', runtimeMinutes: '', language: 'English', trailerUrl: '',
        isFeatured: false, publicationStatus: 'published', availability: 'available',
    });
    const [posterFile, setPosterFile] = useState(null);
    const [movieFile, setMovieFile] = useState(null);
    const [thumbFiles, setThumbFiles] = useState([]);
    const [posterPreview, setPosterPreview] = useState('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');

    useEffect(() => {
        listGenres().then((result) => {
            if (result.success) setGenres((result.genres || []).map((item) => item.name));
            else notify(result.error || 'Unable to load genres for the movie form.', 'error');
        });
        listActors().then((result) => {
            if (result.success) setActors(result.actors || []);
            else notify(result.error || 'Unable to load cast members for the movie form.', 'error');
        });
    }, [listGenres, listActors]);

    useEffect(() => {
        setForm({
            title: movie?.title ?? '',
            genre: movie?.genre ?? 'Action',
            description: movie?.description ?? '',
            rating: String(movie?.rating ?? 8),
            releaseDate: movie?.releaseDate ?? '',
            runtimeMinutes: movie?.runtimeMinutes ?? '',
            language: movie?.language ?? 'English',
            trailerUrl: movie?.trailerUrl ?? '',
            isFeatured: Boolean(movie?.isFeatured),
            publicationStatus: movie?.publicationStatus ?? 'published',
            availability: movie?.availability ?? 'available',
        });
        setCast([]);
        setPosterFile(null);
        setMovieFile(null);
        setThumbFiles([]);
        setMessage('');
    }, [movie]);

    useEffect(() => {
        if (!posterFile) {
            setPosterPreview('');
            return undefined;
        }
        const url = URL.createObjectURL(posterFile);
        setPosterPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [posterFile]);

    const setField = (key, value) => setForm((prev) => ({ ...prev, [key]: value }));
    const toggleCast = (actorId) => setCast((prev) => (
        prev.includes(actorId) ? prev.filter((id) => id !== actorId) : [...prev, actorId]
    ));

    const validate = () => {
        if (!validateRequired(form.title, 200) || !validateRequired(form.description, 10000)
            || !validateRating(form.rating)) {
            return 'Enter a title, description, and rating from 0 to 10.';
        }
        if (!validateYoutubeUrl(form.trailerUrl)) return 'Enter a valid HTTPS YouTube trailer link.';
        if (!movie && (!posterFile || !movieFile)) return 'A poster and movie video are required for new movies.';
        if (posterFile && !validateFile(posterFile)) return 'Poster must be a JPG, PNG or WebP image under 5 MB.';
        if (movieFile && !validateVideo(movieFile)) return 'Movie must be an MP4 or WebM video under 1 GB.';
        if (thumbFiles.length > 10) return 'Upload at most 10 thumbnails.';
        if (thumbFiles.some((file) => !validateFile(file))) return 'Thumbnails must be images under 5 MB.';
        return '';
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        if (busy) return;
        const problem = validate();
        if (problem) {
            setMessage('');
            notify(problem, 'error');
            return;
        }
        setBusy(true);
        setMessage('');
        const body = new FormData();
        Object.entries(form).forEach(([key, value]) => {
            body.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value ?? ''));
        });
        body.set('actorIds', JSON.stringify(cast));
        body.set('actorRoles', JSON.stringify(cast.map(() => 'Cast')));
        if (posterFile) body.set('poster', posterFile);
        if (movieFile) body.set('movie', movieFile);

        const result = await saveMovie({ id: movie?.id, form: body });
        if (!result.success) {
            setBusy(false);
            notify(result.error, 'error');
            return;
        }
        if (thumbFiles.length && result.movie?.id) {
            const images = await saveThumbnails(result.movie.id, thumbFiles);
            if (!images.success) notify(images.error, 'warning');
        }
        setBusy(false);
        setMessage(movie ? 'Movie updated.' : 'Movie uploaded.');
        notify(movie ? 'Movie updated' : 'Movie uploaded');
        if (!movie) {
            event.currentTarget.reset();
            setPosterFile(null);
            setMovieFile(null);
            setThumbFiles([]);
            setCast([]);
            setForm({
                title: '', genre: genres[0] ?? 'Action', description: '', rating: '8.0',
                releaseDate: '', runtimeMinutes: '', language: 'English', trailerUrl: '',
                isFeatured: false, publicationStatus: 'published', availability: 'available',
            });
        }
        onSaved?.(result.movie);
    };

    return (
        <Box component="form" onSubmit={handleSubmit} sx={styles.form}>
            <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                Records, prices, and media are stored in MySQL and private server storage.
            </Typography>
            <TextField label="Movie title" required fullWidth value={form.title}
                inputProps={{ maxLength: 200 }} onChange={(e) => setField('title', e.target.value)} />
            <TextField label="Genre" select required fullWidth value={form.genre}
                onChange={(e) => setField('genre', e.target.value)}>
                {(genres.length ? genres : ['Action']).map((item) => (
                    <MenuItem key={item} value={item}>{item}</MenuItem>
                ))}
            </TextField>
            <TextField label="Description" required multiline minRows={3} fullWidth
                value={form.description} onChange={(e) => setField('description', e.target.value)}
                inputProps={{ maxLength: 10000 }} />
            <Box sx={styles.row}>
                <TextField label="Rating (0–10)" type="number" required sx={styles.grow}
                    value={form.rating} onChange={(e) => setField('rating', e.target.value)}
                    inputProps={{ min: 0, max: 10, step: 0.1 }} />
                <TextField label="Release date" type="date" sx={styles.grow}
                    InputLabelProps={{ shrink: true }} value={form.releaseDate}
                    onChange={(e) => setField('releaseDate', e.target.value)} />
                <TextField label="Runtime (minutes)" type="number" sx={styles.grow}
                    value={form.runtimeMinutes} onChange={(e) => setField('runtimeMinutes', e.target.value)}
                    inputProps={{ min: 1, max: 1000 }} />
            </Box>
            <TextField label="Language" fullWidth value={form.language}
                onChange={(e) => setField('language', e.target.value)} inputProps={{ maxLength: 60 }} />
            <TextField label="YouTube trailer link (optional)" type="url" fullWidth
                placeholder="https://www.youtube.com/watch?v=..." value={form.trailerUrl}
                onChange={(e) => setField('trailerUrl', e.target.value)}
                helperText="Only verified YouTube links are accepted; trailers are labelled as simulated." />
            <Box sx={styles.row}>
                <TextField label="Publication" select fullWidth sx={styles.grow}
                    value={form.publicationStatus}
                    onChange={(e) => setField('publicationStatus', e.target.value)}>
                    <MenuItem value="published">Published</MenuItem>
                    <MenuItem value="draft">Draft</MenuItem>
                    <MenuItem value="archived">Archived</MenuItem>
                </TextField>
                <TextField label="Availability" select fullWidth sx={styles.grow}
                    value={form.availability}
                    onChange={(e) => setField('availability', e.target.value)}>
                    <MenuItem value="available">Available</MenuItem>
                    <MenuItem value="unavailable">Unavailable</MenuItem>
                </TextField>
            </Box>
            <FormControlLabel control={<Checkbox checked={form.isFeatured}
                onChange={(e) => setField('isFeatured', e.target.checked)} />}
                label="Featured on Home page" />

            {actors.length > 0 && (
                <Box sx={styles.uploadBox}>
                    <Typography variant="subtitle2">Cast — select actors and roles</Typography>
                    {actors.map((actor) => (
                        <FormControlLabel key={actor.id}
                            control={<Checkbox checked={cast.includes(actor.id)}
                                onChange={() => toggleCast(actor.id)} />}
                            label={actor.name} />
                    ))}
                </Box>
            )}

            <Box sx={styles.uploadBox}>
                <Typography variant="subtitle2">Poster {movie ? '(optional replacement)' : '(required)'}</Typography>
                <input type="file" accept="image/jpeg,image/png,image/webp"
                    onChange={(e) => setPosterFile(e.target.files?.[0] ?? null)} />
                {(posterPreview || movie?.poster) && (
                    <img src={posterPreview || movie.poster} alt="Poster preview" style={styles.poster} />
                )}
            </Box>
            <Box sx={styles.uploadBox}>
                <Typography variant="subtitle2">Movie video {movie ? '(optional replacement)' : '(required)'}</Typography>
                <input type="file" accept="video/mp4,video/webm"
                    onChange={(e) => setMovieFile(e.target.files?.[0] ?? null)} />
                <Typography variant="caption" sx={{ color: 'var(--muted)' }}>
                    MP4 or WebM, up to 1 GB. {movieFile ? `Selected: ${movieFile.name}` : ''}
                </Typography>
            </Box>
            <Box sx={styles.uploadBox}>
                <Typography variant="subtitle2">Additional thumbnails (optional, max 10)</Typography>
                <input type="file" multiple accept="image/jpeg,image/png,image/webp"
                    onChange={(e) => setThumbFiles(Array.from(e.target.files || []))} />
                {thumbFiles.length > 0 && (
                    <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap' }}>
                        {thumbFiles.map((file, index) => (
                            <img key={`${file.name}-${index}`} src={URL.createObjectURL(file)}
                                alt="Thumbnail preview" style={{ width: 80, height: 55, objectFit: 'cover' }} />
                        ))}
                    </Box>
                )}
            </Box>

            {busy && <Box><LinearProgress /><Typography variant="caption">Uploading. Keep this page open...</Typography></Box>}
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
    row: { display: 'flex', gap: 2, flexWrap: 'wrap' },
    grow: { flex: '1 1 160px', minWidth: 120 },
    uploadBox: {
        display: 'flex', flexDirection: 'column', alignItems: 'flex-start',
        gap: 1, border: '1px dashed var(--border)', padding: 2, borderRadius: 2
    },
    poster: { width: 112, height: 160, objectFit: 'cover', borderRadius: 8 }
};
