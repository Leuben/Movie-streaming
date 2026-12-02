import { useEffect, useState } from 'react';
import { Alert, Box, Button, Chip, CircularProgress, TextField, Typography } from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import MovieCard from '../components/MovieCard';

export default function Recommendations() {
    const {
        recommendations, generateRecommendations, getProfile, savePreferences, listGenres, isAdmin,
        adminRecommendationRuns
    } = useData();
    const { notify } = useNotifications();
    const [items, setItems] = useState([]);
    const [generatedAt, setGeneratedAt] = useState(null);
    const [favourites, setFavourites] = useState([]);
    const [genres, setGenres] = useState([]);
    const [runs, setRuns] = useState([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const load = () => recommendations().then((data) => {
        if (data.success) {
            setItems(data.recommendations || []);
            setGeneratedAt(data.generatedAt || null);
        } else setError(data.error);
    });

    useEffect(() => {
        load();
        getProfile().then((data) => {
            if (data.success) setFavourites(data.user?.favouriteGenres || []);
            else setError(data.error || 'Could not load recommendation preferences.');
        });
        listGenres().then((data) => {
            if (data.success) setGenres(data.genres || []);
            else setError(data.error || 'Could not load genres.');
        });
        if (isAdmin) adminRecommendationRuns().then((data) => {
            if (data.success) setRuns(data.runs || []);
            else setError(data.error || 'Could not load recommendation activity.');
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isAdmin]);

    const generate = async () => {
        setBusy(true);
        setError('');
        const result = await generateRecommendations();
        setBusy(false);
        if (!result.success) {
            setError(result.error);
            return;
        }
        setItems(result.items || []);
        setGeneratedAt(result.generatedAt || new Date().toISOString());
        notify(`Generated ${result.items?.length || 0} recommendations`);
    };

    const toggleGenre = (name) => {
        setFavourites((prev) => (
            prev.includes(name) ? prev.filter((item) => item !== name) : [...prev, name]
        ));
    };

    const saveFavourites = async () => {
        const result = await savePreferences(favourites);
        notify(result.success ? 'Preferences saved' : result.error, result.success ? 'success' : 'error');
        if (result.success) generate();
    };

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 2, flexWrap: 'wrap', mb: 3 }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Recommended For You</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Ranked by PHP using your favourite genres, viewing activity, watchlist, popularity and ratings.
                        {generatedAt ? ` Last generated: ${new Date(generatedAt).toLocaleString()}.` : ''}
                    </Typography>
                </div>
                <Button variant="contained" onClick={generate} disabled={busy}>
                    {busy ? <CircularProgress size={20} color="inherit" /> : 'Refresh recommendations'}
                </Button>
            </Box>

            <Box sx={{ p: 2, mb: 3, borderRadius: 3, background: 'var(--surface)', border: '1px solid var(--border)' }}>
                <Typography variant="subtitle1" gutterBottom>Favourite genres</Typography>
                <Box sx={{ display: 'flex', gap: 1, flexWrap: 'wrap', mb: 2 }}>
                    {(genres.length ? genres : []).map((genre) => (
                        <Chip key={genre.id} label={genre.name} clickable
                            color={favourites.includes(genre.name) ? 'primary' : 'default'}
                            onClick={() => toggleGenre(genre.name)} />
                    ))}
                </Box>
                <Button variant="outlined" size="small" onClick={saveFavourites}>Save preferences</Button>
            </Box>

            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {items.length === 0 ? (
                <Alert severity="info">No recommendations yet. Add favourite genres and refresh.</Alert>
            ) : (
                <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 240px), 1fr))', gap: 3 }}>
                    {items.map((item) => (
                        <Box key={`${item.id}-${item.score}`}>
                            <MovieCard movie={item} />
                            <Chip size="small" color="secondary" sx={{ mt: 1 }}
                                label={`Score ${item.score} — ${item.reason}`} />
                        </Box>
                    ))}
                </Box>
            )}

            {isAdmin && runs.length > 0 && (
                <Box sx={{ mt: 5, p: 2, borderRadius: 3, background: 'var(--surface)', border: '1px solid var(--border)' }}>
                    <Typography variant="h6" gutterBottom>Recommendation runs (admin)</Typography>
                    {runs.map((run) => (
                        <Typography key={run.id} variant="body2">
                            {run.user_name} ({run.email}) — {run.recommendations} results — {run.generated_at}
                        </Typography>
                    ))}
                </Box>
            )}
        </Box>
    );
}
