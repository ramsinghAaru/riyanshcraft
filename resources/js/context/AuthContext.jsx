import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api from '../api/client';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [cartCount, setCartCount] = useState(0);
    const [platform, setPlatform] = useState({
        marketplace_name: 'RIYANSH LIVING',
        tagline: 'HOME DECOR • WOODEN CRAFTS • HANDMADE',
        owner_company: 'RIYANSH TECH SOLUTIONS',
        admin_shop_name: 'Riyansh Craft Studio',
        admin_name: 'Praveen Singh',
        admin_address: '14 Ahirkhedi, Hawabangla, Indore',
        admin_phone: '9203861341',
        online_payment_discount_percent: 5,
        online_payment_discount_max: 500,
    });
    const [toast, setToast] = useState(null);

    const notify = useCallback((message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4500);
    }, []);

    const refreshCartCount = useCallback(async () => {
        if (!localStorage.getItem('rl_token')) {
            setCartCount(0);
            return;
        }
        try {
            const { data } = await api.get('/customer/cart');
            setCartCount(data.item_count || 0);
        } catch {
            setCartCount(0);
        }
    }, []);

    const refreshMe = useCallback(async () => {
        const token = localStorage.getItem('rl_token');
        if (!token) {
            setUser(null);
            setLoading(false);
            return null;
        }
        try {
            const { data } = await api.get('/auth/me');
            setUser(data.user);
            refreshCartCount();
            return data.user;
        } catch {
            localStorage.removeItem('rl_token');
            setUser(null);
            return null;
        } finally {
            setLoading(false);
        }
    }, [refreshCartCount]);

    const refreshPlatform = useCallback(async () => {
        try {
            const { data } = await api.get('/marketplace/home');
            if (data.platform) setPlatform(data.platform);
        } catch {
            // ignore
        }
    }, []);

    useEffect(() => {
        refreshMe();
        refreshPlatform();
    }, [refreshMe, refreshPlatform]);

    const login = async (email, password) => {
        const { data } = await api.post('/auth/login', { email, password });
        localStorage.setItem('rl_token', data.token);
        setUser(data.user);
        refreshCartCount();
        return data.user;
    };

    const logout = async () => {
        try {
            await api.post('/auth/logout');
        } catch {
            // ignore
        }
        localStorage.removeItem('rl_token');
        setUser(null);
        setCartCount(0);
    };

    return (
        <AuthContext.Provider
            value={{
                user,
                setUser,
                loading,
                cartCount,
                refreshCartCount,
                refreshMe,
                login,
                logout,
                platform,
                refreshPlatform,
                toast,
                notify,
            }}
        >
            {children}
            {toast && (
                <div className="fixed bottom-5 right-5 z-50 max-w-sm rounded-xl border px-4 py-3 shadow-lg text-sm font-medium transition-all bg-white border-[#D9CBB8] text-[#2C241E]">
                    <div className="flex items-center gap-2">
                        <span
                            className={`h-2.5 w-2.5 rounded-full ${
                                toast.type === 'error' ? 'bg-red-600' : 'bg-[#2E4F3E]'
                            }`}
                        />
                        <span>{toast.message}</span>
                    </div>
                </div>
            )}
        </AuthContext.Provider>
    );
}

export const useAuth = () => useContext(AuthContext);
