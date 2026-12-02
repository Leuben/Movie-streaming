import { Link } from 'react-router-dom';
import { Box, Typography } from '@mui/material';
import { useData } from '../context/DataContent';

export default function Footer() {
    const { isAdmin } = useData();

    return (
        <Box
            component="footer"
            sx={{
                width: '100%',
                mt: 'auto',
                px: { xs: 2, sm: 4 },
                py: 3,
                display: 'flex',
                flexDirection: 'column',
                alignItems: 'center',
                justifyContent: 'center',
                gap: 1.5,
                textAlign: 'center',
                backgroundColor: '#10141d',
                color: '#e5e7eb',
                borderTop: '1px solid rgba(255,255,255,0.1)',
            }}
        >
            <Typography variant="body2" sx={{ color: '#cbd5e1' }}>
                © {new Date().getFullYear()} RwandaFlix — Cinema without borders.
            </Typography>

            <Box
                sx={{
                    display: 'flex',
                    flexWrap: 'wrap',
                    justifyContent: 'center',
                    alignItems: 'center',
                    gap: { xs: 2, sm: 3 },
                }}
            >
                {[
                    { label: 'Movies', path: '/movies' },
                    { label: 'Genres', path: '/genres' },
                    { label: 'Plans', path: '/subscription' },
                    ...(isAdmin ? [{ label: 'Reports', path: '/reports' }] : []),
                ].map((item) => (
                    <Link
                        key={item.path}
                        to={item.path}
                        style={{
                            color: '#e5b34c',
                            textDecoration: 'none',
                            fontSize: '0.9rem',
                            fontWeight: 600,
                        }}
                    >
                        {item.label}
                    </Link>
                ))}
            </Box>

            <Typography
                variant="caption"
                sx={{ color: '#9ca3af', opacity: 0.85 }}
            >
                Video playback and payment processing are simulated for assessment purposes.
            </Typography>
        </Box>
    );
}
