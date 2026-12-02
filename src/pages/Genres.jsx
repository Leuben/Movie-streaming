import { useEffect, useState } from 'react';
import {
    Alert, Box, Button, Chip, Dialog, DialogActions, DialogContent,
    DialogTitle, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import { validateRequired } from '../utils/validation';

export default function Genres() {
    const { listGenres, saveGenre, removeGenre, isAdmin } = useData();
    const { notify } = useNotifications();
    const [genres, setGenres] = useState([]);
    const [target, setTarget] = useState(null);
    const [form, setForm] = useState({ name: '', description: '' });
    const [error, setError] = useState('');

    const load = () => listGenres().then((data) => {
        if (data.genres) setGenres(data.genres);
        else setError(data.error || 'Could not load genres');
    });
    useEffect(() => { load(); /* eslint-disable-next-line */ }, []);

    const openCreate = () => {
        setTarget({});
        setForm({ name: '', description: '' });
        setError('');
    };
    const openEdit = (genre) => {
        setTarget(genre);
        setForm({ name: genre.name, description: genre.description || '' });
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
        notify(result.success ? 'Genre deleted' : result.error, result.success ? 'success' : 'error');
        load();
    };

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 3, gap: 2 }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Genres</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Browse the catalogue by genre{isAdmin ? ' and manage the database list' : ''}.
                    </Typography>
                </div>
                {isAdmin && <Button variant="contained" onClick={openCreate}>Add genre</Button>}
            </Box>
            {error && !target && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            <Box sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap' }}>
                {genres.map((genre) => (
                    <Box key={genre.id} sx={{ p: 2, minWidth: 180, borderRadius: 3,
                        background: 'var(--surface)', border: '1px solid var(--border)' }}>
                        <Typography fontWeight={700}>{genre.name}</Typography>
                        <Typography variant="body2" sx={{ color: 'var(--muted)', mb: 1 }}>
                            {genre.description || 'No description'}
                        </Typography>
                        <Chip size="small" label={`${genre.movie_count} movie(s)`} />
                        {isAdmin && (
                            <Box sx={{ mt: 1, display: 'flex', gap: 1 }}>
                                <Button size="small" onClick={() => openEdit(genre)}>Edit</Button>
                                <Button size="small" color="error" onClick={() => setTarget({ ...genre, delete: true })}>
                                    Delete
                                </Button>
                            </Box>
                        )}
                    </Box>
                ))}
            </Box>

            <Dialog open={Boolean(target) && !target.delete} onClose={() => setTarget(null)} fullWidth maxWidth="sm">
                <DialogTitle>{target?.id ? 'Edit genre' : 'Create genre'}</DialogTitle>
                <DialogContent sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: '16px !important' }}>
                    {error && <Alert severity="error">{error}</Alert>}
                    <TextField label="Name" value={form.name} fullWidth
                        onChange={(e) => setForm({ ...form, name: e.target.value })} />
                    <TextField label="Description" value={form.description} fullWidth multiline minRows={2}
                        onChange={(e) => setForm({ ...form, description: e.target.value })} />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setTarget(null)}>Cancel</Button>
                    <Button variant="contained" onClick={submit}>Save</Button>
                </DialogActions>
            </Dialog>

            <Dialog open={Boolean(target?.delete)} onClose={() => setTarget(null)}>
                <DialogTitle>Delete genre?</DialogTitle>
                <DialogContent>
                    Delete “{target?.name}”? Genres used by movies cannot be deleted.
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setTarget(null)}>Cancel</Button>
                    <Button color="error" variant="contained" onClick={remove}>Delete</Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}
