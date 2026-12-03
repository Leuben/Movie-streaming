import { useEffect, useState } from 'react';
import {
    Alert, Avatar, Box, Button, Chip, Dialog, DialogActions, DialogContent,
    DialogTitle, TextField, Typography, CircularProgress, Divider
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import { validateFile, validateRequired } from '../utils/validation';

export default function Actors() {
    const { listActors, getActorDetails, saveActor, removeActor, isAdmin } = useData();
    const { notify } = useNotifications();
    const [actors, setActors] = useState([]);
    const [query, setQuery] = useState('');
    const [target, setTarget] = useState(null);
    const [form, setForm] = useState({ name: '', bio: '' });
    const [photo, setPhoto] = useState(null);
    const [error, setError] = useState('');
    const [details, setDetails] = useState(null);
    const [detailsOpen, setDetailsOpen] = useState(false);
    const [detailsLoading, setDetailsLoading] = useState(false);
    const [detailsError, setDetailsError] = useState('');


    const load = (q = query) => listActors(q).then((data) => {
        if (data.actors) setActors(data.actors);
        else setError(data.error || 'Could not load actors');
    });

    const openDetails = async (actor) => {
        setDetailsOpen(true);
        setDetails(null);
        setDetailsError('');
        setDetailsLoading(true);

        try {
            const data = await getActorDetails(actor.id);
            if (data?.actor) {
                setDetails(data);
            } else {
                setDetailsError(data?.error || 'Could not load actor details.');
            }
        } catch (err) {
            setDetailsError(err.message || 'Could not load actor details.');
        } finally {
            setDetailsLoading(false);
        }
    };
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

            <Box sx={{
                display: 'grid',
                gridTemplateColumns: 'repeat(auto-fill, minmax(170px, 1fr))',
                gap: 2
            }}>
                {actors.map((actor) => (
                    <Box
                        key={actor.id}
                        sx={{
                            p: 1.75,
                            borderRadius: 3,
                            background: 'var(--surface)',
                            border: '1px solid var(--border)',
                            display: 'flex',
                            flexDirection: 'column',
                            alignItems: 'center',
                            textAlign: 'center',
                            transition: 'transform 0.2s ease, box-shadow 0.2s ease',
                            '&:hover': {
                                transform: 'translateY(-4px)',
                                boxShadow: 3
                            }
                        }}
                    >
                        <Avatar
                            src={actor.photoUrl || undefined}
                            alt={actor.name}
                            sx={{
                                width: 76,
                                height: 76,
                                mb: 1.25,
                                fontSize: 28
                            }}
                        >
                            {actor.name?.charAt(0)}
                        </Avatar>

                        <Typography
                            fontWeight={700}
                            sx={{
                                width: '100%',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                                whiteSpace: 'nowrap'
                            }}
                            title={actor.name}
                        >
                            {actor.name}
                        </Typography>

                        <Chip
                            size="small"
                            sx={{ mt: 0.75, mb: 1.5 }}
                            label={`${actor.movie_count || 0} movie(s)`}
                        />

                        <Button
                            size="small"
                            variant="contained"
                            fullWidth
                            onClick={() => openDetails(actor)}
                        >
                            View Details
                        </Button>

                        {isAdmin && (
                            <Box sx={{
                                display: 'flex',
                                gap: 1,
                                mt: 1,
                                width: '100%'
                            }}>
                                <Button
                                    size="small"
                                    fullWidth
                                    onClick={() => openEdit(actor)}
                                >
                                    Edit
                                </Button>
                                <Button
                                    size="small"
                                    color="error"
                                    fullWidth
                                    onClick={() => setTarget({ ...actor, delete: true })}
                                >
                                    Delete
                                </Button>
                            </Box>
                        )}
                    </Box>
                ))}
            </Box>

            <Dialog
                open={detailsOpen}
                onClose={() => setDetailsOpen(false)}
                fullWidth
                maxWidth="xl"
                scroll="paper"
                sx={{
                    '& .MuiDialog-paper': {
                        minHeight: '88vh',
                        maxHeight: '95vh',
                        borderRadius: { xs: 0, md: 3 }
                    }
                }}
            >
                <DialogTitle sx={{
                    display: 'flex',
                    justifyContent: 'space-between',
                    alignItems: 'center',
                    gap: 2,
                    borderBottom: '1px solid var(--border)'
                }}>
                    <Box>
                        <Typography variant="h5" fontWeight={800}>
                            Actor Profile
                        </Typography>
                        <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                            Complete actor information and movie appearances
                        </Typography>
                    </Box>
                    {isAdmin && details?.actor && (
                        <Chip label={`Actor ID: ${details.actor.id}`} />
                    )}
                </DialogTitle>

                <DialogContent dividers sx={{ p: { xs: 2, md: 4 } }}>
                    {detailsLoading && (
                        <Box sx={{ display: 'flex', justifyContent: 'center', py: 8 }}>
                            <CircularProgress />
                        </Box>
                    )}

                    {detailsError && (
                        <Alert severity="error" sx={{ mb: 2 }}>
                            {detailsError}
                        </Alert>
                    )}

                    {details?.actor && (
                        <Box>
                            {/* Actor profile header */}
                            <Box sx={{
                                display: 'grid',
                                gridTemplateColumns: {
                                    xs: '1fr',
                                    md: '260px 1fr'
                                },
                                gap: 4,
                                mb: 4
                            }}>
                                <Avatar
                                    variant="rounded"
                                    src={details.actor.photoUrl || undefined}
                                    alt={details.actor.name}
                                    sx={{
                                        width: '100%',
                                        height: { xs: 260, md: 320 },
                                        fontSize: 80,
                                        borderRadius: 3,
                                        bgcolor: 'action.hover'
                                    }}
                                >
                                    {details.actor.name?.charAt(0)}
                                </Avatar>

                                <Box sx={{
                                    display: 'flex',
                                    flexDirection: 'column',
                                    justifyContent: 'center',
                                    gap: 2
                                }}>
                                    <Box>
                                        <Typography
                                            variant="overline"
                                            sx={{ color: 'var(--muted)' }}
                                        >
                                            ACTOR / CAST MEMBER
                                        </Typography>

                                        <Typography
                                            variant="h3"
                                            fontWeight={800}
                                            sx={{
                                                fontSize: {
                                                    xs: '2rem',
                                                    md: '2.8rem'
                                                },
                                                overflowWrap: 'anywhere'
                                            }}
                                        >
                                            {details.actor.name}
                                        </Typography>
                                    </Box>

                                    <Box sx={{
                                        display: 'flex',
                                        flexWrap: 'wrap',
                                        gap: 1
                                    }}>
                                        <Chip
                                            color="primary"
                                            label={`${details.movies?.length || 0} movie appearance(s)`}
                                        />
                                        {isAdmin && (
                                            <Chip
                                                variant="outlined"
                                                label={`Actor ID: ${details.actor.id}`}
                                            />
                                        )}
                                    </Box>

                                    <Divider />

                                    <Typography variant="h6" fontWeight={700}>
                                        Biography
                                    </Typography>

                                    <Typography
                                        sx={{
                                            color: 'var(--muted)',
                                            whiteSpace: 'pre-wrap',
                                            lineHeight: 1.9
                                        }}
                                    >
                                        {details.actor.bio ||
                                            'No biography has been added for this actor.'}
                                    </Typography>
                                </Box>
                            </Box>

                            <Divider sx={{ mb: 3 }} />

                            {/* Actor filmography */}
                            <Box sx={{ mb: 3 }}>
                                <Typography variant="h5" fontWeight={800}>
                                    Filmography
                                </Typography>
                                <Typography
                                    variant="body2"
                                    sx={{ color: 'var(--muted)', mt: 0.5 }}
                                >
                                    Movies and roles associated with this actor.
                                </Typography>
                            </Box>

                            {details.movies?.length ? (
                                <Box sx={{
                                    display: 'grid',
                                    gridTemplateColumns: {
                                        xs: '1fr',
                                        sm: 'repeat(auto-fill, minmax(300px, 1fr))'
                                    },
                                    gap: 3
                                }}>
                                    {details.movies.map((movie) => (
                                        <Box
                                            key={movie.id}
                                            sx={{
                                                display: 'grid',
                                                gridTemplateColumns: '120px 1fr',
                                                gap: 2,
                                                p: 2,
                                                border: '1px solid var(--border)',
                                                borderRadius: 3,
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
                                                        height: 175,
                                                        objectFit: 'cover',
                                                        borderRadius: 2
                                                    }}
                                                />
                                            ) : (
                                                <Box sx={{
                                                    height: 175,
                                                    borderRadius: 2,
                                                    bgcolor: 'action.hover',
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    justifyContent: 'center',
                                                    textAlign: 'center',
                                                    p: 1
                                                }}>
                                                    <Typography variant="caption">
                                                        No poster available
                                                    </Typography>
                                                </Box>
                                            )}

                                            <Box sx={{
                                                display: 'flex',
                                                flexDirection: 'column',
                                                gap: 1,
                                                minWidth: 0
                                            }}>
                                                <Typography
                                                    variant="h6"
                                                    fontWeight={800}
                                                    sx={{ overflowWrap: 'anywhere' }}
                                                >
                                                    {movie.title}
                                                </Typography>

                                                <Typography variant="body2">
                                                    **Role:** {movie.role || 'Cast'}
                                                </Typography>

                                                {movie.genre && (
                                                    <Typography variant="body2">
                                                        Genre: {movie.genre}
                                                    </Typography>
                                                )}

                                                {movie.releaseDate && (
                                                    <Typography variant="body2">
                                                        Release date: {String(movie.releaseDate).slice(0, 10)}
                                                    </Typography>
                                                )}

                                                {movie.runtimeMinutes != null && (
                                                    <Typography variant="body2">
                                                        Runtime: {movie.runtimeMinutes} minutes
                                                    </Typography>
                                                )}

                                                {movie.language && (
                                                    <Typography variant="body2">
                                                        Language: {movie.language}
                                                    </Typography>
                                                )}

                                                {movie.rating != null && (
                                                    <Typography variant="body2">
                                                        Rating: {Number(movie.rating).toFixed(1)}
                                                    </Typography>
                                                )}

                                                {isAdmin && (
                                                    <Typography
                                                        variant="caption"
                                                        sx={{ color: 'var(--muted)' }}
                                                    >
                                                        Publication: {movie.publicationStatus || 'Unknown'}
                                                        {' · '}
                                                        Availability: {movie.availability || 'Unknown'}
                                                    </Typography>
                                                )}
                                            </Box>

                                            {movie.description && (
                                                <Box sx={{ gridColumn: '1 / -1' }}>
                                                    <Divider sx={{ mb: 1 }} />
                                                    <Typography
                                                        variant="body2"
                                                        sx={{
                                                            color: 'var(--muted)',
                                                            whiteSpace: 'pre-wrap',
                                                            lineHeight: 1.7
                                                        }}
                                                    >
                                                        {movie.description}
                                                    </Typography>
                                                </Box>
                                            )}
                                        </Box>
                                    ))}
                                </Box>
                            ) : (
                                <Alert severity="info">
                                    No publicly available movie appearances found.
                                </Alert>
                            )}
                        </Box>
                    )}
                </DialogContent>

                <DialogActions sx={{
                    p: 2,
                    borderTop: '1px solid var(--border)',
                    justifyContent: 'space-between'
                }}>
                    <Box>
                        {isAdmin && details?.actor && (
                            <Button
                                variant="contained"
                                onClick={() => {
                                    const actor = details.actor;
                                    setDetailsOpen(false);
                                    openEdit(actor);
                                }}
                            >
                                Edit Profile
                            </Button>
                        )}
                    </Box>

                    <Button onClick={() => setDetailsOpen(false)}>
                        Close
                    </Button>
                </DialogActions>
            </Dialog>

            <Dialog open={Boolean(target) && !target.delete} onClose={() => setTarget(null)} fullWidth maxWidth="sm">
                <DialogTitle>{target?.id ? 'Edit actor' : 'Create actor'}</DialogTitle>
                <DialogContent sx={{ display: 'flex', flexDirection: 'column', gap: 2, pt: '16px !important' }}>
                    {error && <Alert severity="error">{error}</Alert>}

                    {target?.id && (
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 2 }}>
                            <Avatar
                                src={target.photoUrl || undefined}
                                alt={target.name}
                                sx={{ width: 76, height: 76 }}
                            >
                                {target.name?.charAt(0)}
                            </Avatar>
                            <Box>
                                <Typography fontWeight={700}>
                                    Current profile photo
                                </Typography>
                                <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                                    Select a new image below to replace it.
                                </Typography>
                            </Box>
                        </Box>
                    )}

                    <TextField label="Name" fullWidth value={form.name}
                        onChange={(e) => setForm({ ...form, name: e.target.value })} />
                    <TextField label="Biography" fullWidth multiline minRows={3} value={form.bio}
                        onChange={(e) => setForm({ ...form, bio: e.target.value })} />
                    <Typography variant="body2" fontWeight={600}>Profile photo (JPG, PNG or WebP; maximum 5 MB)</Typography>\n                    <input type="file" accept="image/jpeg,image/png,image/webp"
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
