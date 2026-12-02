import { useEffect, useState } from 'react';
import { Alert, Box, Button, MenuItem, TextField, Typography } from '@mui/material';
import { useData } from '../context/DataContent';
import { useNotifications } from '../context/NotificationContext';
import MovieCard from '../components/MovieCard';

export default function Watchlist() {
    const { filteredWatchlist, listGenres, refreshWatchlist, watchlist, watchlistError } = useData();
    const { notify } = useNotifications();
    const [genres, setGenres] = useState([]);
    const [filters, setFilters] = useState({ genre: 'All', minRating: '', fromDate: '', toDate: '' });
    const [items, setItems] = useState([]);
    const [error, setError] = useState('');
    const [genreError, setGenreError] = useState('');

    useEffect(() => {
        listGenres().then((data) => {
            if (data.success) setGenres(data.genres || []);
            else setGenreError(data.error || 'Could not load genre filters');
        });
    }, [listGenres]);

    useEffect(() => {
        filteredWatchlist(filters).then((data) => {
            if (data.success) {
                setItems(data.watchlist || []);
                setError('');
            } else setError(data.error || 'Could not load watchlist');
        });
    }, [filteredWatchlist, filters, watchlist]);

    const setField = (key, value) => setFilters((prev) => ({ ...prev, [key]: value }));

    return (
        <Box sx={{ p: 3 }}>
            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 3, gap: 2, flexWrap: 'wrap' }}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>My Watchlist</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Movies saved to your MySQL watchlist — {watchlist.length} title(s).
                    </Typography>
                </div>
                <Button variant="outlined" onClick={async () => {
                    const result = await refreshWatchlist();
                    notify(result.success ? 'Watchlist refreshed' : result.error,
                        result.success ? 'success' : 'error');
                }}>Refresh</Button>
            </Box>

            <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 2, mb: 4 }}>
                <TextField select label="Genre" value={filters.genre} fullWidth
                    onChange={(e) => setField('genre', e.target.value)}>
                    <MenuItem value="All">All genres</MenuItem>
                    {genres.map((genre) => <MenuItem key={genre.id} value={genre.name}>{genre.name}</MenuItem>)}
                </TextField>
                <TextField select label="Minimum rating" value={filters.minRating} fullWidth
                    onChange={(e) => setField('minRating', e.target.value)}>
                    <MenuItem value="">Any</MenuItem>
                    <MenuItem value="7">7.0+</MenuItem>
                    <MenuItem value="8">8.0+</MenuItem>
                    <MenuItem value="9">9.0+</MenuItem>
                </TextField>
                <TextField label="Released from" type="date" value={filters.fromDate} fullWidth
                    InputLabelProps={{ shrink: true }} onChange={(e) => setField('fromDate', e.target.value)} />
                <TextField label="Released to" type="date" value={filters.toDate} fullWidth
                    InputLabelProps={{ shrink: true }} onChange={(e) => setField('toDate', e.target.value)} />
            </Box>

            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {genreError && <Alert severity="error" sx={{ mb: 2 }}>{genreError}</Alert>}
            {watchlistError && <Alert severity="error" sx={{ mb: 2 }}>{watchlistError}</Alert>}
            {items.length === 0 ? (
                <Alert severity="info">No saved movies match these filters.</Alert>
            ) : (
                <Box sx={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 240px), 1fr))', gap: 3 }}>
                    {items.map((movie) => <MovieCard key={movie.id} movie={movie} />)}
                </Box>
            )}
        </Box>
    );
}
