
import { Link } from 'react-router-dom';
import { Alert } from '@mui/material';
import { useData } from '../context/DataContent';
import MovieCard from '../components/MovieCard';
import './Home.scss';

export default function Home() {
    const {
        featuredMovies,
        currentUser,
        movies,
        moviesLoading,
        moviesError,
        isLoggedIn,
        isAdmin
    } = useData();

    const user = currentUser;

    const featured = featuredMovies[0] || movies[0];
    const trendingMovies = movies.slice(0, 6);
    const actionMovies = movies
        .filter(movie => movie.genre === 'Action')
        .slice(0, 6);

    return (
        <div className="rf-home">
            {moviesError && <Alert severity="error" sx={{ m: 2 }}>{moviesError}</Alert>}
            {!moviesError && moviesLoading && movies.length === 0 && (
                <Alert severity="info" sx={{ m: 2 }}>Loading the movie catalogue…</Alert>
            )}
            {!moviesError && !moviesLoading && movies.length === 0 && (
                <Alert severity="info" sx={{ m: 2 }}>No available movies are published yet.</Alert>
            )}

            {/* CINEMATIC HERO */}
            <section className="rf-hero">

                {featured && (
                    <div
                        className="rf-hero-image"
                        style={{
                            backgroundImage:
                                `url("${encodeURI(featured.poster)}")`
                        }}
                    />
                )}

                <div className="rf-hero-overlay" />

                <div className="rf-hero-content">

                    <div className="rf-eyebrow">
                        <span className="rf-gold-dot" />
                        RWANDAFLIX CINEMA
                    </div>

                    <p className="rf-welcome">
                        {isLoggedIn
                            ? `Welcome back, ${user.name}`
                            : 'Welcome to RwandaFlix'}
                    </p>

                    <h1>
                        Stories Worth
                        <span> Watching.</span>
                    </h1>

                    <p className="rf-hero-description">
                        Discover extraordinary movies, unforgettable
                        characters, and thrilling adventures.
                        Your cinematic journey starts here.
                    </p>

                    {featured && (
                        <div className="rf-featured-info">
                            <span className="rf-featured-label">
                                FEATURED MOVIE
                            </span>

                            <h2>{featured.title}</h2>

                            <div className="rf-movie-meta">
                                <span>★ {featured.rating}</span>
                                <span>{featured.genre}</span>
                            </div>

                            <p>{featured.description}</p>
                        </div>
                    )}

                    <div className="rf-hero-actions">
                        <Link
                            to="/movies"
                            className="rf-btn rf-btn-primary"
                        >
                            ▶ Explore Movies
                        </Link>

                        <Link
                            to={isLoggedIn ? (isAdmin ? '/dashboard' : '/profile') : '/login'}
                            className="rf-btn rf-btn-outline"
                        >
                            {isLoggedIn
                                ? (isAdmin ? 'My Dashboard' : 'My Profile')
                                : 'Get Started'}
                        </Link>
                    </div>

                </div>

                <div className="rf-hero-number">
                    RWANDAFLIX
                </div>

            </section>

            {/* WELCOME STRIP */}
            <section className="rf-discover-strip">
                <div>
                    <span className="rf-strip-eyebrow">
                        DISCOVER • WATCH • ENJOY
                    </span>

                    <h2>
                        Entertainment without boundaries.
                    </h2>
                </div>

                <p>
                    Explore our growing collection of
                    {` ${movies.length} `}movies.
                </p>
            </section>

            {/* FEATURED MOVIES */}
            <section className="rf-movie-section">

                <div className="rf-section-heading">
                    <div>
                        <span className="rf-section-eyebrow">
                            EDITOR'S PICKS
                        </span>

                        <h2>
                            <span className="rf-heading-accent" />
                            Featured Movies
                        </h2>

                        <p>
                            Handpicked stories for your next movie night.
                        </p>
                    </div>

                    <Link to="/movies" className="rf-view-all">
                        View all →
                    </Link>
                </div>

                <div className="rf-movie-grid">
                    {featuredMovies.map(movie => (
                        <MovieCard
                            key={movie.id}
                            movie={movie}
                        />
                    ))}
                </div>

            </section>

            {/* TRENDING MOVIES */}
            <section className="rf-movie-section">

                <div className="rf-section-heading">
                    <div>
                        <span className="rf-section-eyebrow">
                            EXPLORE THE COLLECTION
                        </span>

                        <h2>
                            <span className="rf-heading-accent" />
                            Discover Movies
                        </h2>

                        <p>
                            Explore great stories across different genres.
                        </p>
                    </div>

                    <Link to="/movies" className="rf-view-all">
                        Explore library →
                    </Link>
                </div>

                <div className="rf-movie-grid">
                    {trendingMovies.map(movie => (
                        <MovieCard
                            key={movie.id}
                            movie={movie}
                        />
                    ))}
                </div>

            </section>

            {/* ACTION MOVIES */}
            {actionMovies.length > 0 && (
                <section className="rf-movie-section">

                    <div className="rf-section-heading">
                        <div>
                            <span className="rf-section-eyebrow">
                                ADRENALINE & ADVENTURE
                            </span>

                            <h2>
                                <span className="rf-heading-accent" />
                                Action & Adventure
                            </h2>

                            <p>
                                Big adventures and unforgettable action.
                            </p>
                        </div>

                        <Link to="/movies" className="rf-view-all">
                            More movies →
                        </Link>
                    </div>

                    <div className="rf-movie-grid">
                        {actionMovies.map(movie => (
                            <MovieCard
                                key={movie.id}
                                movie={movie}
                            />
                        ))}
                    </div>

                </section>
            )}

            {/* MEMBERSHIP BANNER */}
            <section className="rf-membership">
                <div>
                    <span className="rf-section-eyebrow">
                        YOUR CINEMA. YOUR EXPERIENCE.
                    </span>

                    <h2>
                        Make every movie night unforgettable.
                    </h2>

                    <p>
                        Build your watchlist, discover new favorites,
                        and explore RwandaFlix.
                    </p>

                    <Link
                        to={isLoggedIn
                            ? '/subscription'
                            : '/login'}
                        className="rf-btn rf-btn-primary"
                    >
                        {isLoggedIn
                            ? 'View Subscription Plans'
                            : 'Join RwandaFlix'}
                    </Link>
                </div>
            </section>

            {/* FOOTER */}
            <footer className="rf-home-footer">
                <strong>RWANDAFLIX</strong>
                <p>
                    Your world of cinema.
                </p>
            </footer>

        </div>
    );
}
