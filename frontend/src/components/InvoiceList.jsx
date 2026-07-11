import { useEffect, useState } from 'react';
import { useLedgerStore } from '../store/useLedgerStore';
import "../styles/InvoiceList.css";

export default function InvoiceList() {
    const { 
        invoices, 
        accounts, 
        fetchInvoices, 
        fetchAccounts, 
        createAccount, 
        createInvoice, 
        payInvoice, 
        refundPayment,
        createMockInvoice, 
        loading, 
        error 
    } = useLedgerStore();

    // UI Interactive States
    const [payInvoiceId, setPayInvoiceId] = useState(null);
    const [payAmountInput, setPayAmountInput] = useState("");
    const [showAddAccountModal, setShowAddAccountModal] = useState(false);
    const [showCreateInvoiceModal, setShowCreateInvoiceModal] = useState(false);

    // Add Account Form State
    const [accName, setAccName] = useState("");
    const [accType, setAccType] = useState("asset");
    const [accCurrency, setAccCurrency] = useState("USD");

    // Create Invoice Form State
    const [invAccountId, setInvAccountId] = useState("");
    const [invDueDate, setInvDueDate] = useState("");
    const [invCurrency, setInvCurrency] = useState("USD");
    const [invItems, setInvItems] = useState([{ description: "", quantity: 1, unit_price_cents: 0 }]);

    useEffect(() => {
        fetchInvoices();
        fetchAccounts();
    }, [fetchInvoices, fetchAccounts]);

    // Handle Payment Action
    const handlePaySubmit = async (e, invoiceId, maxAmountCents) => {
        e.preventDefault();
        const amt = parseFloat(payAmountInput);
        if (isNaN(amt) || amt <= 0) {
            alert("Please enter a valid payment amount.");
            return;
        }

        const cents = Math.round(amt * 100);
        if (cents > maxAmountCents) {
            alert(`Payment exceeds the remaining invoice balance of $${(maxAmountCents / 100).toFixed(2)}.`);
            return;
        }

        try {
            await payInvoice(invoiceId, cents);
            setPayInvoiceId(null);
            setPayAmountInput("");
            alert("Payment recorded successfully!");
        } catch (err) {
            const message = err.response?.data?.error || "Payment failed.";
            alert(message);
        }
    };

    // Handle Refund Action
    const handleRefund = async (paymentId) => {
        if (!window.confirm("Refund this payment? This will reverse the ledger posting and reopen the invoice if needed.")) {
            return;
        }

        try {
            await refundPayment(paymentId);
            alert("Payment refunded successfully.");
        } catch (err) {
            const message = err.response?.data?.error || "Refund failed.";
            alert(message);
        }
    };

    // Handle Create Account Action
    const handleCreateAccount = async (e) => {
        e.preventDefault();
        if (!accName.trim()) {
            alert("Account name is required.");
            return;
        }
        try {
            await createAccount({ name: accName, type: accType, currency: accCurrency });
            setShowAddAccountModal(false);
            setAccName("");
            alert("Account created successfully!");
        } catch (err) {
            const message = err.response?.data?.error || "Failed to create account.";
            alert(message);
        }
    };

    // Handle Custom Invoice Line Item changes
    const updateItem = (index, field, value) => {
        const updated = [...invItems];
        if (field === 'quantity') {
            updated[index][field] = parseInt(value) || 0;
        } else if (field === 'unit_price_cents') {
            // Treat user inputs as float dollars and convert to integer cents
            updated[index][field] = Math.round(parseFloat(value) * 100) || 0;
        } else {
            updated[index][field] = value;
        }
        setInvItems(updated);
    };

    const addLineItem = () => {
        setInvItems([...invItems, { description: "", quantity: 1, unit_price_cents: 0 }]);
    };

    const removeLineItem = (index) => {
        if (invItems.length === 1) return;
        setInvItems(invItems.filter((_, i) => i !== index));
    };

    // Handle Create Invoice Action
    const handleCreateInvoice = async (e) => {
        e.preventDefault();
        if (!invAccountId) {
            alert("Please select a customer account.");
            return;
        }
        if (!invDueDate) {
            alert("Due date is required.");
            return;
        }
        const hasInvalidItem = invItems.some(i => !i.description.trim() || i.quantity <= 0 || i.unit_price_cents < 0);
        if (hasInvalidItem) {
            alert("Please fill in all line item details correctly.");
            return;
        }

        try {
            await createInvoice({
                account_id: invAccountId,
                due_date: invDueDate,
                currency: invCurrency,
                items: invItems
            });
            setShowCreateInvoiceModal(false);
            // Reset
            setInvAccountId("");
            setInvDueDate("");
            setInvItems([{ description: "", quantity: 1, unit_price_cents: 0 }]);
            alert("Invoice created successfully!");
        } catch (err) {
            const message = err.response?.data?.error || "Failed to create invoice.";
            alert(message);
        }
    };

    // Derived Statistics
    const outstandingInvoices = invoices.filter(inv => inv.outstanding_balance_cents > 0);
    const paidInvoicesCount = invoices.length - outstandingInvoices.length;
    const totalOutstandingCents = outstandingInvoices.reduce((sum, inv) => sum + inv.outstanding_balance_cents, 0);

    return (
        <div className="dashboard-container">
            {/* Stats Dashboard */}
            <div className="stats-grid">
                <div className="stat-card">
                    <span className="stat-label">Total Outstanding Payables</span>
                    <span className="stat-value accent">
                        ${(totalOutstandingCents / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                    </span>
                </div>
                <div className="stat-card">
                    <span className="stat-label">Active Invoices</span>
                    <span className="stat-value">{invoices.length}</span>
                </div>
                <div className="stat-card">
                    <span className="stat-label">Paid Invoices</span>
                    <span className="stat-value success">{paidInvoicesCount}</span>
                </div>
            </div>

            {/* Split Grid */}
            <div className="dashboard-grid">
                
                {/* Left Column: Ledger Accounts */}
                <div className="sidebar">
                    <div className="panel-header">
                        <h2 className="panel-title">Ledger Accounts</h2>
                        <button 
                            className="btn-primary btn-sm"
                            onClick={() => setShowAddAccountModal(true)}
                        >
                            + Add Account
                        </button>
                    </div>

                    <div className="account-list">
                        {accounts.length === 0 ? (
                            <div className="empty-state" style={{ padding: '20px' }}>No ledger accounts.</div>
                        ) : (
                            accounts.map(acc => {
                                const balance = acc.balance_cents ?? 0;
                                const isPositive = balance > 0;
                                const isNegative = balance < 0;
                                const balanceClass = isPositive ? 'positive' : isNegative ? 'negative' : 'neutral';
                                
                                return (
                                    <div key={acc.id} className="account-card">
                                        <div className="account-name">{acc.name}</div>
                                        <div className="account-meta">
                                            <span className="account-type-badge">{acc.type}</span>
                                            <span>{acc.currency}</span>
                                        </div>
                                        <div className={`account-balance ${balanceClass}`}>
                                            {isPositive ? '+' : ''}${(balance / 100).toFixed(2)}
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>

                {/* Right Column: Invoices & Payment Controls */}
                <div className="main-panel">
                    <div className="panel-header">
                        <h2 className="panel-title">Accounts Payable Invoices</h2>
                        <div style={{ display: 'flex', gap: '0.75rem' }}>
                            <button 
                                className="btn-secondary"
                                onClick={createMockInvoice}
                                disabled={loading}
                            >
                                + Quick Mock Invoice
                            </button>
                            <button 
                                className="btn-success"
                                onClick={() => {
                                    if (accounts.length === 0) {
                                        alert("Please create at least one ledger account first.");
                                        return;
                                    }
                                    setShowCreateInvoiceModal(true);
                                }}
                            >
                                Create Invoice
                            </button>
                        </div>
                    </div>

                    {error && <div className="glass-card" style={{ padding: '12px 20px', borderLeft: '4px solid var(--color-danger)', color: '#f87171' }}><strong>Error:</strong> {error}</div>}

                    <ul className="invoice-list">
                        {invoices.length === 0 ? (
                            <li className="empty-state">No invoices found. Use the buttons above to create an invoice and seed ledger postings!</li>
                        ) : (
                            invoices.map(invoice => {
                                const outstandingCents = invoice.outstanding_balance_cents;
                                const isPaid = outstandingCents === 0;
                                const statusText = invoice.display_status || invoice.status;
                                const dueDate = new Date(invoice.due_date).toLocaleDateString('en-US', {
                                    year: 'numeric', month: 'short', day: 'numeric'
                                });
                                const customerAccountName = accounts.find(a => a.id === invoice.account_id)?.name || `Account #${invoice.account_id}`;

                                return (
                                    <li key={invoice.id} className={`invoice-card ${isPaid ? 'is-paid' : statusText === 'overdue' ? 'is-overdue' : ''}`}>
                                        <div className="invoice-card-header">
                                            <div>
                                                <h3>
                                                    Invoice #{invoice.id}
                                                    <span className={`status-badge status-${statusText}`}>
                                                        {statusText}
                                                    </span>
                                                </h3>
                                                <div className="invoice-customer">Customer: {customerAccountName}</div>
                                            </div>
                                            <div style={{ textAlign: 'right' }}>
                                                <div style={{ fontSize: '1.25rem', fontWeight: '700' }}>
                                                    ${(invoice.total_amount_cents / 100).toFixed(2)} {invoice.currency}
                                                </div>
                                                <div style={{ fontSize: '0.75rem', color: 'var(--text-secondary)' }}>
                                                    Total amount
                                                </div>
                                            </div>
                                        </div>

                                        <div className="invoice-meta-row">
                                            <div className="meta-item">
                                                <span className="meta-label">Outstanding</span>
                                                <span className="meta-value" style={{ color: isPaid ? 'var(--color-success)' : '#fbbf24', fontWeight: '700' }}>
                                                    ${(outstandingCents / 100).toFixed(2)} {invoice.currency}
                                                </span>
                                            </div>
                                            <div className="meta-item">
                                                <span className="meta-label">Due Date</span>
                                                <span className="meta-value">{dueDate}</span>
                                            </div>
                                            <div className="meta-item">
                                                <span className="meta-label">Total Line Items</span>
                                                <span className="meta-value">{invoice.items?.length || 0}</span>
                                            </div>
                                            <div className="meta-item">
                                                <span className="meta-label">Total Payments</span>
                                                <span className="meta-value">{invoice.payments?.length || 0}</span>
                                            </div>
                                        </div>

                                        {/* Line Items List */}
                                        {invoice.items?.length > 0 && (
                                            <div className="line-items-section">
                                                <h4 className="section-title">Invoice Line Items</h4>
                                                <ul className="items-list">
                                                    {invoice.items.map(item => (
                                                        <li key={item.id} className="item-row">
                                                            <span className="item-desc">{item.description}</span>
                                                            <span className="item-calc">
                                                                {item.quantity} × ${(item.unit_price_cents / 100).toFixed(2)}
                                                            </span>
                                                            <span className="item-total">${(item.total_amount_cents / 100).toFixed(2)}</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}

                                        {/* Payments Log */}
                                        {invoice.payments?.length > 0 && (
                                            <div className="payments-section">
                                                <h4 className="section-title">Payment History</h4>
                                                <ul className="payments-list">
                                                    {invoice.payments.map(payment => (
                                                        <li key={payment.id} className="payment-row">
                                                            <div>
                                                                <span className="payment-date">
                                                                    {new Date(payment.created_at).toLocaleString()}
                                                                </span>
                                                                <span className="payment-ref-id">
                                                                    Ref ID: {payment.id}
                                                                </span>
                                                                <span className={payment.status === 'success' ? 'payment-status-success' : 'payment-status-failed'}>
                                                                    ({payment.status})
                                                                </span>
                                                            </div>
                                                            <span className="payment-amount">
                                                                +${(payment.amount_cents / 100).toFixed(2)}
                                                            </span>
                                                            {payment.status === 'success' && (
                                                                <button
                                                                    type="button"
                                                                    className="btn-danger btn-sm"
                                                                    onClick={() => handleRefund(payment.id)}
                                                                    disabled={loading}
                                                                    style={{ marginLeft: '1rem' }}
                                                                >
                                                                    Refund
                                                                </button>
                                                            )}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}

                                        {/* Inline Payment Form */}
                                        {!isPaid && (
                                            <div>
                                                <div className="pay-action-row">
                                                    {payInvoiceId !== invoice.id ? (
                                                        <button 
                                                            className="btn-primary"
                                                            onClick={() => {
                                                                setPayInvoiceId(invoice.id);
                                                                setPayAmountInput((outstandingCents / 100).toString());
                                                            }}
                                                        >
                                                            Pay Invoice
                                                        </button>
                                                    ) : (
                                                        <button 
                                                            className="btn-secondary btn-sm"
                                                            onClick={() => setPayInvoiceId(null)}
                                                        >
                                                            Cancel
                                                        </button>
                                                    )}
                                                </div>

                                                {payInvoiceId === invoice.id && (
                                                    <form 
                                                        className="pay-form" 
                                                        onSubmit={(e) => handlePaySubmit(e, invoice.id, outstandingCents)}
                                                    >
                                                        <div className="input-group">
                                                            <label className="input-label">Payment Amount ($)</label>
                                                            <input 
                                                                type="number" 
                                                                step="0.01"
                                                                className="form-control"
                                                                placeholder="0.00"
                                                                value={payAmountInput}
                                                                onChange={(e) => setPayAmountInput(e.target.value)}
                                                                min="0.01"
                                                                max={outstandingCents / 100}
                                                                required
                                                            />
                                                        </div>
                                                        <button 
                                                            type="submit" 
                                                            className="btn-success"
                                                            disabled={loading}
                                                        >
                                                            {loading ? "Authorizing..." : "Submit Payment"}
                                                        </button>
                                                    </form>
                                                )}
                                            </div>
                                        )}
                                    </li>
                                );
                            })
                        )}
                    </ul>
                </div>
            </div>

            {/* Modal: Add Account */}
            {showAddAccountModal && (
                <div className="modal-overlay">
                    <form className="modal-content" onSubmit={handleCreateAccount}>
                        <div className="modal-header">
                            <h3 className="modal-title">Create Ledger Account</h3>
                            <button 
                                type="button" 
                                className="modal-close"
                                onClick={() => setShowAddAccountModal(false)}
                            >
                                &times;
                            </button>
                        </div>

                        <div className="form-group">
                            <label>Account Name</label>
                            <input 
                                type="text"
                                className="form-control"
                                placeholder="e.g. Acme Logistics Corp"
                                value={accName}
                                onChange={(e) => setAccName(e.target.value)}
                                required
                            />
                        </div>

                        <div className="form-row">
                            <div className="form-group">
                                <label>Account Classification</label>
                                <select 
                                    className="form-control"
                                    value={accType}
                                    onChange={(e) => setAccType(e.target.value)}
                                >
                                    <option value="asset">Asset (Cash/Bank)</option>
                                    <option value="liability">Liability (Payable)</option>
                                    <option value="equity">Equity</option>
                                    <option value="revenue">Revenue</option>
                                    <option value="expense">Expense</option>
                                </select>
                            </div>

                            <div className="form-group">
                                <label>Currency</label>
                                <select 
                                    className="form-control"
                                    value={accCurrency}
                                    onChange={(e) => setAccCurrency(e.target.value)}
                                >
                                    <option value="USD">USD ($)</option>
                                    <option value="EUR">EUR (€)</option>
                                    <option value="GBP">GBP (£)</option>
                                    <option value="CAD">CAD ($)</option>
                                </select>
                            </div>
                        </div>

                        <button 
                            type="submit" 
                            className="btn-primary"
                            style={{ justifyContent: 'center', marginTop: '0.5rem' }}
                            disabled={loading}
                        >
                            {loading ? "Writing Ledger..." : "Register Account"}
                        </button>
                    </form>
                </div>
            )}

            {/* Modal: Create Invoice */}
            {showCreateInvoiceModal && (
                <div className="modal-overlay">
                    <form className="modal-content" style={{ maxWidth: '650px' }} onSubmit={handleCreateInvoice}>
                        <div className="modal-header">
                            <h3 className="modal-title">Create Accounts Payable Invoice</h3>
                            <button 
                                type="button" 
                                className="modal-close"
                                onClick={() => setShowCreateInvoiceModal(false)}
                            >
                                &times;
                            </button>
                        </div>

                        <div className="form-group">
                            <label>Debtor Customer Account</label>
                            <select 
                                className="form-control"
                                value={invAccountId}
                                onChange={(e) => setInvAccountId(e.target.value)}
                                required
                            >
                                <option value="">-- Select Ledger Account --</option>
                                {accounts.map(acc => (
                                    <option key={acc.id} value={acc.id}>{acc.name} ({acc.currency})</option>
                                ))}
                            </select>
                        </div>

                        <div className="form-row">
                            <div className="form-group">
                                <label>Invoice Due Date</label>
                                <input 
                                    type="date"
                                    className="form-control"
                                    value={invDueDate}
                                    onChange={(e) => setInvDueDate(e.target.value)}
                                    required
                                />
                            </div>

                            <div className="form-group">
                                <label>Invoice Currency</label>
                                <select 
                                    className="form-control"
                                    value={invCurrency}
                                    onChange={(e) => setInvCurrency(e.target.value)}
                                >
                                    <option value="USD">USD ($)</option>
                                    <option value="EUR">EUR (€)</option>
                                    <option value="GBP">GBP (£)</option>
                                    <option value="CAD">CAD ($)</option>
                                </select>
                            </div>
                        </div>

                        <div className="form-group">
                            <label style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                <span>Line Items</span>
                                <button 
                                    type="button" 
                                    className="btn-primary btn-sm"
                                    onClick={addLineItem}
                                >
                                    + Add Item
                                </button>
                            </label>

                            <div className="list-builder">
                                {invItems.map((item, index) => (
                                    <div key={index} className="list-builder-row">
                                        <div className="form-group">
                                            <label style={{ fontSize: '0.65rem' }}>Description</label>
                                            <input 
                                                type="text"
                                                className="form-control"
                                                placeholder="e.g. Fuel surcharge"
                                                value={item.description}
                                                onChange={(e) => updateItem(index, 'description', e.target.value)}
                                                required
                                            />
                                        </div>
                                        <div className="form-group">
                                            <label style={{ fontSize: '0.65rem' }}>Qty</label>
                                            <input 
                                                type="number"
                                                className="form-control"
                                                placeholder="1"
                                                value={item.quantity}
                                                onChange={(e) => updateItem(index, 'quantity', e.target.value)}
                                                min="1"
                                                required
                                            />
                                        </div>
                                        <div className="form-group">
                                            <label style={{ fontSize: '0.65rem' }}>Unit Price ($)</label>
                                            <input 
                                                type="number"
                                                step="0.01"
                                                className="form-control"
                                                placeholder="0.00"
                                                onChange={(e) => updateItem(index, 'unit_price_cents', e.target.value)}
                                                min="0.00"
                                                required
                                            />
                                        </div>
                                        <button 
                                            type="button" 
                                            className="btn-danger"
                                            onClick={() => removeLineItem(index)}
                                            disabled={invItems.length === 1}
                                            style={{ height: '38px', width: '38px' }}
                                        >
                                            &times;
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <button 
                            type="submit" 
                            className="btn-success"
                            style={{ justifyContent: 'center', marginTop: '0.5rem' }}
                            disabled={loading}
                        >
                            {loading ? "Publishing Invoice..." : "Publish Invoice"}
                        </button>
                    </form>
                </div>
            )}
        </div>
    );
}