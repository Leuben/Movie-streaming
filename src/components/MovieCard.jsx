import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
    Alert, Button, Chip, CircularProgress, Dialog, DialogActions, DialogContent,
    DialogTitle, Divider, Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import '../assets/styles/components/_card.scss';

/** Strict allow-list prevents arbitrary URLs from being rendered as trailer links. */
function safeYoutubeLink(raw) {
    if (!raw) return '';
    try {
        const url = new URL(raw);
        return url.protocol === 'https:'
            && ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be']
                .includes(url.hostname.toLowerCase())
            ? url.href : '';
    } catch {
        return '';
    }
}

export default function MovieCard({ movie }) {
    const {
        currentUser, isLoggedIn, watchlistIds, addToWatchlist, removeFromWatchlist,
        getMovie, recordView
    } = useData();
    const { notify } = useNotifications();
    const navigate = useNavigate();

    const [open, setOpen] = useState(false);
    const [playing, setPlaying] = useState(false);
    const [details, setDetails] = useState(null);
    const [loadingDetails, setLoadingDetails] = useState(false);
    const [detailError, setDetailError] = useState('');
    const [busy, setBusy] = useState(false);

    const saved = watchlistIds.includes(Number(movie.id));
    const videoUrl = movie.video || movie.videoUrl || '';
    const trailerUrl = safeYoutubeLink(movie.trailerUrl || movie.trailer_url || '');

    useEffect(() => {
        if (!open || details?.movie?.id === movie.id) return;
        let cancelled = false;
        setLoadingDetails(true);
        setDetailError('');
        getMovie(movie.id).then((result) => {
            if (cancelled) return;
            if (result.success && result.movie) setDetails(result);
            else setDetailError(result.error || 'Unable to load movie details.');
        }).finally(() => {
            if (!cancelled) setLoadingDetails(false);
        });
        return () => { cancelled = true; };
    }, [open, movie.id, getMovie, details?.movie?.id]);

    const closeDialog = () => {
        setPlaying(false);
        setOpen(false);
    };

    const openDetails = () => {
        setPlaying(false);
        setDetails(null);
        setDetailError('');
        setOpen(true);
    };

    const openPlayer = () => {
        setPlaying(true);
        setOpen(true);
        if (isLoggedIn) {
            recordView(movie.id, 0, false).then((result) => {
                if (!result.success) notify(result.error, 'warning');
            });
        }
    };

    const toggleWatchlist = async () => {
        if (!isLoggedIn) {
            closeDialog();
            navigate('/login');
            return;
        }
        if (busy) return;
        setBusy(true);
        const result = saved
            ? await removeFromWatchlist(movie.id)
            : await addToWatchlist(movie.id);
        setBusy(false);
        notify(result.success ? result.message : result.error, result.success ? 'success' : 'error');
    };

    const detailMovie = details?.movie || movie;
    const cast = details?.cast || [];
    const images = details?.images || [];
    const stats = details?.stats || {};

    return (
        <>
            <article className="rf-movie-card">
                <div className="rf-card-poster">
                    <img src={movie.poster} alt={movie.title} loading="lazy" />
                    <span className="rf-card-rating">★ {Number(movie.rating).toFixed(1)}</span>
                    <div className="rf-card-overlay">
                        <button type="button" className="rf-card-play" onClick={openPlayer}
                            aria-label={`Watch ${movie.title}`} title="Watch Movie">▶</button>
                    </div>
                </div>
                <div className="rf-card-content">
                    <span className="rf-card-genre">{movie.genre}</span>
                    <h3 title={movie.title}>{movie.title}</h3>
                    <p className="rf-card-description">{movie.description}</p>
                    <div className="rf-card-actions" style={{ flexWrap: 'wrap' }}>
                        <button type="button" className="rf-card-details-btn" onClick={openPlayer}>
                            ▶ Watch Movie
                        </button>
                        <button type="button" className="rf-card-details-btn" onClick={openDetails}>
                            View Details
                        </button>
                        <button type="button" disabled={busy}
                            className={`rf-card-watchlist-btn ${saved ? 'saved' : ''}`}
                            onClick={toggleWatchlist}>
                            {saved ? '✓ Saved' : '+ Watchlist'}
                        </button>
                    </div>
                </div>
            </article>

            <Dialog open={open} onClose={closeDialog} fullWidth maxWidth="md"
                PaperProps={{ sx: {
                    backgroundColor: 'var(--surface)', color: 'var(--text)',
                    borderRadius: '18px', border: '1px solid var(--border)'
                } }}>
                <DialogTitle sx={{ fontWeight: 800 }}>
                    {detailMovie.title}
                    {detailMovie.releaseDate && (
                        <Typography variant="caption" sx={{ ml: 1, color: 'var(--muted)' }}>
                            ({detailMovie.releaseDate.slice(0, 4)})
                        </Typography>
                    )}
                </DialogTitle>
                <DialogContent dividers>
                    {loadingDetails && <CircularProgress size={22} sx={{ mb: 2 }} />}
                    {detailError && <Alert severity="error" sx={{ mb: 2 }}>{detailError}</Alert>}
                    {playing ? (
                        videoUrl ? (
                            <>
                                <video key={`${movie.id}-player`} src={videoUrl} poster={movie.poster}
                                    controls playsInline preload="metadata"
                                    style={{ display: 'block', width: '100%', maxHeight: '65vh',
                                        background: '#000', borderRadius: 12, mb: 2 }}>
                                    Your browser does not support HTML5 video playback.
                                </video>
                                <Chip size="small" label="Simulated playback — viewing activity stored in MySQL" />
                            </>
                        ) : (
                            <Typography sx={{ mb: 2 }}>This movie has no uploaded video yet.</Typography>
                        )
                    ) : (
                        <img src={movie.poster} alt={movie.title} className="rf-dialog-image" />
                    )}

                    <Typography sx={{ color: '#d6a64c', mt: 2, mb: 1 }}>
                        {detailMovie.genre} • ★ {Number(detailMovie.rating).toFixed(1)}
                        {detailMovie.runtimeMinutes ? ` • ${detailMovie.runtimeMinutes} min` : ''}
                        {detailMovie.language ? ` • ${detailMovie.language}` : ''}
                    </Typography>
                    <Typography sx={{ lineHeight: 1.8 }}>{detailMovie.description}</Typography>

                    {cast.length > 0 && (
                        <>
                            <Divider sx={{ my: 2, borderColor: 'var(--border)' }} />
                            <Typography variant="subtitle2" gutterBottom>Cast</Typography>
                            {cast.map((member) => (
                                <Chip key={member.id} sx={{ mr: 1, mb: 1 }}
                                    label={`${member.actor_name} — ${member.role_name}`} />
                            ))}
                        </>
                    )}

                    {images.length > 0 && (
                        <>
                            <Divider sx={{ my: 2, borderColor: 'var(--border)' }} />
                            <Typography variant="subtitle2" gutterBottom>More images</Typography>
                            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
                                {images.filter((image) => image.kind === 'thumbnail').map((image) => (
                                    <img key={image.id} src={image.url} alt="Movie thumbnail"
                                        style={{ width: 100, height: 70, objectFit: 'cover', borderRadius: 6 }} />
                                ))}
                            </div>
                        </>
                    )}

                    <Divider sx={{ my: 2, borderColor: 'var(--border)' }} />
                    <Typography variant="body2" sx={{ color: 'var(--muted)' }}>
                        Popularity: {detailMovie.popularity ?? 0} • Views: {stats.viewCount ?? 0}
                        {' '}• Watchlist adds: {stats.watchlistCount ?? 0}
                        {stats.averageSimulatedDurationSeconds
                            ? ` • Avg simulated viewing: ${Math.round(stats.averageSimulatedDurationSeconds)}s` : ''}
                    </Typography>
                    {!trailerUrl && (
                        <Typography variant="caption" sx={{ display: 'block', mt: 1, color: 'var(--muted)' }}>
                            Trailer simulation: no verified YouTube trailer is registered for this title.
                        </Typography>
                    )}
                </DialogContent>
                <DialogActions sx={{ p: 2, flexWrap: 'wrap', gap: 1 }}>
                    {videoUrl && !playing && (
                        <Button variant="contained" onClick={openPlayer}>▶ Watch Movie</Button>
                    )}
                    {trailerUrl && (
                        <Button component="a" href={trailerUrl} target="_blank" rel="noopener noreferrer"
                            sx={{ color: '#d6a64c' }}>
                            Simulated trailer (opens YouTube)
                        </Button>
                    )}
                    <Button onClick={toggleWatchlist} disabled={busy || saved} sx={{ color: 'var(--text)' }}>
                        {saved ? '✓ In Watchlist' : '+ Add to Watchlist'}
                    </Button>
                    <Button onClick={closeDialog} sx={{ color: 'var(--text)' }}>Close</Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
