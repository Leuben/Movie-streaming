import { useEffect, useState } from 'react';
import {
    Alert, Avatar, Box, Button, Chip, Dialog, DialogActions, DialogContent,
    DialogTitle, TextField, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import { validateFile, validateRequired } from '../utils/validation';

export default function Actors() {
    const { listActors, saveActor, removeActor, isAdmin } = useData();
    const { notify } = useNotifications();
    const [actors, setActors] = useState([]);
    const [query, setQuery] = useState('');
    const [target, setTarget] = useState(null);
    const [form, setForm] = useState({ name: '', bio: '' });
    const [photo, setPhoto] = useState(null);
    const [error, setError] = useState('');

    const load = (q = query) => listActors(q).then((data) => {
        if (data.actors) setActors(data.actors);
        else setError(data.error || 'Could not load actors');
    });
    useEffect(() => { load(''); /* eslint-disable-next-line */ }, []);

    const openCreate = () => {
        setTarget({});
        setForm({ name: '', bio: '' });
        setPhoto(null);
        setError('');
    };
    const openEdit = (actor) => {
        setTarget(actor);
        setForm({ name: actor.name, bio: actor.bio || '' });
        setPhoto(null);
        setError('');
    };

    const submit = async () => {
        if (!validateRequired(form.name, 120)) {
            setError('Enter an actor name.');
            return;
        }
        if (photo && !validateFile(photo)) {
            setError('Photo must be a JPG, PNG or WebP image under 5 MB.');
            return;
        }
        const result = await saveActor({ ...form, id: target.id, photo });
        if (!result.success) {
            setError(result.error);
            return;
        }
        setTarget(null);
        notify('Actor saved');
        load();
    };

    const remove = async () => {
        const result = await removeActor(target.id);
        setTarget(null);
        notify(result.success ? 'Actor deleted' : result.error, result.success ? 'success' : 'error');
        load();
    };

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 3, gap: 2, flexWrap: 'wrap' }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Actors & Cast</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Cast members linked to movies through the movie_cast table.
                    </Typography>
                </div>
                {isAdmin && <Button variant="contained" onClick={openCreate}>Add actor</Button>}
            </Box>

            <TextField label="Search actors" value={query} sx={{ mb: 3, maxWidth: 400 }}
                onChange={(e) => { setQuery(e.target.value); load(e.target.value); }} />
            {error && !target && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

            <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 2 }}>
                {actors.map((actor) => (
                    <Box key={actor.id} sx={{ p: 2, borderRadius: 3, background: 'var(--surface)', border: '1px solid var(--border)' }}>
                        <Box sx={{ display: 'flex', gap: 2, alignItems: 'center' }}>
                            <Avatar src={actor.photoUrl || undefined} alt={actor.name}>{actor.name.charAt(0)}</Avatar>
                            <Box>
                                <Typography fontWeight={700}>{actor.name}</Typography>
                                <Chip size="small" label={`${actor.movie_count} movie(s)`} />
                            </Box>
                        </Box>
                        {actor.bio && <Typography variant="body2" sx={{ color: 'var(--muted)', mt: 1 }}>{actor.bio}</Typography>}
                        {isAdmin && (
                            <Box sx={{ display: 'flex', gap: 1, mt: 2 }}>
                                <Button size="small" onClick={() => openEdit(actor)}>Edit</Button>
                                <Button size="small" color="error" onClick={() => setTarget({ ...actor, delete: true })}>Delete</Button>
                            </Box>
                        )}
                    </Box>
                ))}
            </Box>

            <Dialog open={Boolean(target) && !target.delete} onClose={() => setTarget(null)} fullWidth maxWidth="sm">
                <DialogTitle>{target?.id ? 'Edit actor' : 'Create actor'}</DialogTitle>
                <DialogContent sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: '16px !important' }}>
                    {error && <Alert severity="error">{error}</Alert>}
                    <TextField label="Name" fullWidth value={form.name}
                        onChange={(e) => setForm({ ...form, name: e.target.value })} />
                    <TextField label="Biography" fullWidth multiline minRows={3} value={form.bio}
                        onChange={(e) => setForm({ ...form, bio: e.target.value })} />
                    <input type="file" accept="image/jpeg,image/png,image/webp"
                        onChange={(e) => setPhoto(e.target.files?.[0] ?? null)} />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setTarget(null)}>Cancel</Button>
                    <Button variant="contained" onClick={submit}>Save</Button>
                </DialogActions>
            </Dialog>

            <Dialog open={Boolean(target?.delete)} onClose={() => setTarget(null)}>
                <DialogTitle>Delete actor?</DialogTitle>
                <DialogContent>This removes “{target?.name}” and cast links (movie records remain).</DialogContent>
                <DialogActions>
                    <Button onClick={() => setTarget(null)}>Cancel</Button>
                    <Button color="error" variant="contained" onClick={remove}>Delete</Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}
