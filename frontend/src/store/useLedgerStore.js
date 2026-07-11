import { create } from 'zustand';
import api from '../services/api';

export const useLedgerStore = create((set, get) => ({
    // State variables
    invoices: [],
    accounts: [],
    loading: false,
    error: null,

    // Action to fetch all invoices
    fetchInvoices: async () => {
        set({ loading: true, error: null });
        try {
            const response = await api.get('/invoices');
            set({ invoices: response.data, loading: false });
        } catch (error) {
            set({ error: error.message, loading: false });
            console.error("Failed to fetch invoices", error);
        }
    },

    // Action to fetch all accounts
    fetchAccounts: async () => {
        try {
            const response = await api.get('/accounts');
            set({ accounts: response.data });
        } catch (error) {
            console.error("Failed to fetch accounts", error);
        }
    },

    // Action to create a new account
    createAccount: async (accountData) => {
        set({ loading: true, error: null });
        try {
            await api.post('/accounts', accountData);
            await get().fetchAccounts();
            set({ loading: false });
        } catch (error) {
            const msg = error.response?.data?.error || error.message;
            set({ error: msg, loading: false });
            throw error;
        }
    },

    // Action to create a new custom invoice
    createInvoice: async (invoiceData) => {
        set({ loading: true, error: null });
        try {
            await api.post('/invoices', invoiceData);
            await get().fetchInvoices();
            await get().fetchAccounts();
            set({ loading: false });
        } catch (error) {
            const msg = error.response?.data?.error || error.message;
            set({ error: msg, loading: false });
            throw error;
        }
    },

    // Action to process a payment
    payInvoice: async (invoiceId, amountCents) => {
        set({ loading: true, error: null });
        try {
            const idempotencyKey = (typeof crypto !== 'undefined' && crypto.randomUUID)
                ? crypto.randomUUID()
                : `pay-${invoiceId}-${Date.now()}-${Math.random().toString(36).substr(2, 9)}`;

            await api.post(`/invoices/${invoiceId}/pay`, {
                amount_cents: amountCents,
                idempotency_key: idempotencyKey,
            });
            
            await get().fetchInvoices();
            await get().fetchAccounts();
            set({ loading: false });
        } catch (error) {
            console.error("Payment failed", error);
            const errorMessage = error.response?.data?.error || "Payment processing failed";
            set({ error: errorMessage, loading: false });
            throw error;
        }
    },

    // Action to refund a payment
    refundPayment: async (paymentId) => {
        set({ loading: true, error: null });
        try {
            await api.post(`/payments/${paymentId}/refund`);
            await get().fetchInvoices();
            await get().fetchAccounts();
            set({ loading: false });
        } catch (error) {
            const errorMessage = error.response?.data?.error || "Refund failed";
            set({ error: errorMessage, loading: false });
            console.error("Refund failed", error);
            throw error;
        }
    },

    // Action to create a new mock invoice
    createMockInvoice: async () => {
        set({ loading: true, error: null });
        try {
            await api.post('/invoices');
            await get().fetchInvoices();
            await get().fetchAccounts();
            set({ loading: false });
        } catch (error) {
            set({ error: error.message, loading: false });
            console.error("Failed to create invoice", error);
        }
    },
}));