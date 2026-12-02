import { useEffect, useState } from 'react';
import { Alert, Box, MenuItem, Pagination, TextField, Typography } from '@mui/material';
import { useData } from '../context/DataContent';
import MovieCard from '../components/MovieCard';

export default function Movies() {
    const { catalog, listGenres } = useData();
    const [genres, setGenres] = useState([]);
    const [filters, setFilters] = useState({
        q: '', genre: 'All', minRating: '', year: '', sort: 'popularity', order: 'desc'
    });
    const [result, setResult] = useState({ movies: [], total: 0, pages: 1 });
    const [page, setPage] = useState(1);
    const [error, setError] = useState('');
    const [genreError, setGenreError] = useState('');
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        listGenres().then((data) => {
            if (data.success) setGenres(data.genres || []);
            else setGenreError(data.error || 'Unable to load genre filters.');
        });
    }, [listGenres]);

    useEffect(() => {
        const timer = setTimeout(async () => {
            setLoading(true);
            const data = await catalog({ ...filters, page });
            if (data.success) {
                setResult(data);
                setError('');
            } else {
                setError(data.error || 'Could not load movies');
            }
            setLoading(false);
        }, 180);
        return () => clearTimeout(timer);
    }, [catalog, filters, page]);

    const update = (key, value) => {
        setFilters((prev) => ({ ...prev, [key]: value }));
        setPage(1);
    };

    const years = [];
    const currentYear = new Date().getFullYear();
    for (let year = currentYear; year >= currentYear - 20; year -= 1) years.push(year);

    return (
        <Box sx={styles.page}>
            <Box sx={styles.header}>
                <div>
                    <Typography variant="h4" component="h1" fontWeight={800}>Movie Library</Typography>
                    <Typography sx={{ color: 'var(--muted)' }}>
                        Search, filter and sort every available title. Results come from the server.
                    </Typography>
                </div>
                <Box sx={styles.badge}>{result.total} results</Box>
            </Box>

            <Box sx={styles.filters}>
                <TextField label="Search movies" fullWidth value={filters.q}
                    onChange={(event) => update('q', event.target.value)} />
                <TextField select label="Genre" fullWidth value={filters.genre}
                    onChange={(event) => update('genre', event.target.value)}>
                    <MenuItem value="All">All genres</MenuItem>
                    {genres.map((genre) => (
                        <MenuItem key={genre.id} value={genre.name}>{genre.name}</MenuItem>
                    ))}
                </TextField>
                <TextField select label="Minimum rating" fullWidth value={filters.minRating}
                    onChange={(event) => update('minRating', event.target.value)}>
                    <MenuItem value="">Any rating</MenuItem>
                    <MenuItem value="7">7.0+</MenuItem>
                    <MenuItem value="8">8.0+</MenuItem>
                    <MenuItem value="9">9.0+</MenuItem>
                </TextField>
                <TextField select label="Release year" fullWidth value={filters.year}
                    onChange={(event) => update('year', event.target.value)}>
                    <MenuItem value="">Any year</MenuItem>
                    {years.map((year) => <MenuItem key={year} value={year}>{year}</MenuItem>)}
                </TextField>
                <TextField select label="Sort by" fullWidth value={filters.sort}
                    onChange={(event) => update('sort', event.target.value)}>
                    <MenuItem value="popularity">Popularity</MenuItem>
                    <MenuItem value="rating">Highest rated</MenuItem>
                    <MenuItem value="releaseDate">Release date</MenuItem>
                    <MenuItem value="title">Title</MenuItem>
                    <MenuItem value="newest">Newest added</MenuItem>
                </TextField>
                <TextField select label="Order" fullWidth value={filters.order}
                    onChange={(event) => update('order', event.target.value)}>
                    <MenuItem value="desc">Descending</MenuItem>
                    <MenuItem value="asc">Ascending</MenuItem>
                </TextField>
            </Box>

            {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
            {genreError && <Alert severity="error" sx={{ mb: 2 }}>{genreError}</Alert>}
            {loading ? (
                <Typography sx={{ p: 3 }}>Loading movies...</Typography>
            ) : result.movies.length === 0 ? (
                <Alert severity="info">No movies match your filters.</Alert>
            ) : (
                <Box sx={styles.grid}>
                    {result.movies.map((movie) => <MovieCard key={movie.id} movie={movie} />)}
                </Box>
            )}

            {result.pages > 1 && (
                <Box display="flex" justifyContent="center" mt={4}>
                    <Pagination count={result.pages} page={page}
                        onChange={(_event, value) => setPage(value)} color="primary" />
                </Box>
            )}
        </Box>
    );
}

const styles = {
    page: { p: 'clamp(12px, 3vw, 24px)', width: '100%', minWidth: 0 },
    header: { display: 'flex', justifyContent: 'space-between', alignItems: 'center',
        gap: 2, flexWrap: 'wrap', mb: 3 },
    badge: { px: 2, py: 1, borderRadius: 99, background: 'var(--surface)',
        border: '1px solid var(--border)', color: '#d6a64c', fontWeight: 700 },
    filters: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 180px), 1fr))',
        gap: 2, mb: 4 },
    grid: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 240px), 1fr))',
        gap: 3, alignItems: 'stretch' }
};
