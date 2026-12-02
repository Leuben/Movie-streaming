import { Link } from 'react-router-dom';
import { Box, Button, Typography } from '@mui/material';

export default function NotFound({ forbidden = false }) {
    return (
        <Box sx={{ textAlign: 'center', py: 10, px: 2, color: 'var(--text)' }}>
            <Typography variant="h1" sx={{ fontSize: 72, fontWeight: 900, color: '#d6a64c' }}>
                {forbidden ? '403' : '404'}
            </Typography>
            <Typography variant="h5" gutterBottom>
                {forbidden ? 'Access denied' : 'Page not found'}
            </Typography>
            <Typography sx={{ color: 'var(--muted)', mb: 3 }}>
                {forbidden
                    ? 'Your account does not have permission to view this area.'
                    : 'The page you requested does not exist.'}
            </Typography>
            <Button variant="contained" component={Link} to="/">Back to home</Button>
        </Box>
    );
}
