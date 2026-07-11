// src/App.jsx
import InvoiceList from './components/InvoiceList';
import './index.css';

function App() {
  return (
    <div className="app-container">
        <header className="header">
            <h1>UltraShip Ledger</h1>
        </header>
        <main className="main-content">
            <InvoiceList />
        </main>
    </div>
  );
}

export default App;