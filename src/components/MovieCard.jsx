import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
    Button,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Typography
} from '@mui/material';
import { useData } from '../context/DataContent';
import '../assets/styles/components/_card.scss';

export default function MovieCard({ movie }) {
    const { currentUser, addToWatchlist, isLoggedIn } = useData();
    const [open, setOpen] = useState(false);
    const [playing, setPlaying] = useState(false);
    const navigate = useNavigate();

    const isInWatchlist = currentUser?.watchlist?.includes(movie.id) ?? false;
    const videoUrl = movie.video || movie.videoUrl || '';
    const rawTrailer = movie.trailerUrl || movie.trailer_url || movie.trailer || '';

    // Only permit YouTube trailer links. Don't put arbitrary stored URLs in href.
    const youtubeTrailer = (() => {
        if (!rawTrailer) return '';
        try {
            const url = new URL(rawTrailer);
            const hostname = url.hostname.toLowerCase();
            return url.protocol === 'https:' &&
                ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be'].includes(hostname)
                ? url.href : '';
        } catch {
            return '';
        }
    })();

    const closeDialog = () => {
        setPlaying(false); // Unmounts the video element and stops playback.
        setOpen(false);
    };

    const openDetails = () => {
        setPlaying(false);
        setOpen(true);
    };

    const openPlayer = () => {
        setPlaying(true);
        setOpen(true);
    };

    const handleWatchlist = () => {
        if (!isLoggedIn) {
            closeDialog();
            navigate('/login');
            return;
        }
        if (!isInWatchlist) addToWatchlist(movie.id);
    };

    return (
        <>
            <article className="rf-movie-card">
                <div className="rf-card-poster">
                    <img src={movie.poster} alt={movie.title} loading="lazy" />
                    <span className="rf-card-rating">★ {movie.rating}</span>
                    <div className="rf-card-overlay">
                        <button
                            type="button"
                            className="rf-card-play"
                            onClick={openPlayer}
                            aria-label={`Watch ${movie.title}`}
                            title="Watch Movie"
                        >
                            ▶
                        </button>
                    </div>
                </div>

                <div className="rf-card-content">
                    <span className="rf-card-genre">{movie.genre}</span>
                    <h3 title={movie.title}>{movie.title}</h3>
                    <p className="rf-card-description">{movie.description}</p>

                    <div className="rf-card-actions" style={{ flexWrap: 'wrap' }}>
                        <button
                            type="button"
                            className="rf-card-details-btn"
                            onClick={openPlayer}
                        >
                            ▶ Watch Movie
                        </button>
                        <button
                            type="button"
                            className="rf-card-details-btn"
                            onClick={openDetails}
                        >
                            View Details
                        </button>
                        <button
                            type="button"
                            className={`rf-card-watchlist-btn ${isInWatchlist ? 'saved' : ''}`}
                            onClick={handleWatchlist}
                            disabled={isInWatchlist}
                        >
                            {isInWatchlist ? '✓ Saved' : '+ Watchlist'}
                        </button>
                    </div>
                </div>
            </article>

            <Dialog
                open={open}
                onClose={closeDialog}
                fullWidth
                maxWidth="md"
                PaperProps={{
                    sx: {
                        backgroundColor: '#171923',
                        color: '#f5f5f5',
                        borderRadius: '18px',
                        border: '1px solid rgba(214,166,76,0.2)'
                    }
                }}
            >
                <DialogTitle sx={{ fontWeight: 800 }}>{movie.title}</DialogTitle>
                <DialogContent>
                    {playing ? (
                        videoUrl ? (
                            <video
                                key={`${movie.id}-player`}
                                src={videoUrl}
                                poster={movie.poster}
                                controls
                                playsInline
                                preload="metadata"
                                style={{
                                    display: 'block',
                                    width: '100%',
                                    maxHeight: '70vh',
                                    background: '#000',
                                    borderRadius: '12px',
                                    marginBottom: '16px'
                                }}
                            >
                                Your browser does not support HTML5 video playback.
                            </video>
                        ) : (
                            <Typography sx={{ mb: 2 }}>
                                This movie does not have an uploaded video yet.
                            </Typography>
                        )
                    ) : (
                        <img
                            src={movie.poster}
                            alt={movie.title}
                            className="rf-dialog-image"
                        />
                    )}
                    <Typography
                        variant="subtitle1"
                        sx={{ color: '#d6a64c', marginBottom: 2 }}
                    >
                        {movie.genre} • ★ {movie.rating}
                    </Typography>
                    <Typography variant="body1" sx={{ lineHeight: 1.8 }}>
                        {movie.description}
                    </Typography>
                </DialogContent>
                <DialogActions sx={{ padding: 2, flexWrap: 'wrap', gap: 1 }}>
                    {videoUrl && !playing && (
                        <Button
                            variant="contained"
                            onClick={() => setPlaying(true)}
                            sx={{ backgroundColor: '#e50914', '&:hover': { backgroundColor: '#b80712' } }}
                        >
                            ▶ Watch Movie
                        </Button>
                    )}
                    {youtubeTrailer && (
                        <Button
                            component="a"
                            href={youtubeTrailer}
                            target="_blank"
                            rel="noopener noreferrer"
                            sx={{ color: '#d6a64c' }}
                        >
                            Watch Trailer
                        </Button>
                    )}
                    <Button onClick={handleWatchlist} disabled={isInWatchlist} sx={{ color: '#f5f5f5' }}>
                        {isInWatchlist ? '✓ In Watchlist' : '+ Add to Watchlist'}
                    </Button>
                    <Button onClick={closeDialog} sx={{ color: '#f5f5f5' }}>
                        Close
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}