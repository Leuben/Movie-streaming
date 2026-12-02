import { createContext, useCallback, useContext, useState } from 'react';
import { Alert, Snackbar } from '@mui/material';

const NotificationContext = createContext(null);

/**
 * MUI Snackbar-based notifications. Keeps the project dependency footprint
 * unchanged while giving every page success/error feedback.
 */
export const NotificationProvider = ({ children }) => {
    const [notice, setNotice] = useState(null);

    const notify = useCallback((message, severity = 'success') => {
        if (!message) return;
        setNotice({ message, severity, key: Date.now() });
    }, []);

    const close = useCallback((_event, reason) => {
        if (reason === 'clickaway') return;
        setNotice(null);
    }, []);

    return (
        <NotificationContext.Provider value={{ notify }}>
            {children}
            <Snackbar
                key={notice?.key ?? 'closed'}
                open={Boolean(notice)}
                autoHideDuration={5000}
                onClose={close}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
            >
                {notice ? (
                    <Alert onClose={close} severity={notice.severity} variant="filled" sx={{ width: '100%' }}>
                        {notice.message}
                    </Alert>
                ) : undefined}
            </Snackbar>
        </NotificationContext.Provider>
    );
};

export const useNotifications = () => useContext(NotificationContext);
