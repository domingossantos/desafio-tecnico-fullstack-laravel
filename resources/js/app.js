import './bootstrap';
import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

import departments from './pages/departments';
import reimbursements from './pages/reimbursements';
import details from './pages/details';
import wizard from './pages/wizard';

// Componentes Alpine das telas (o Alpine vem junto com o Livewire).
const register = () => {
    window.Alpine.data('departmentsPage', departments);
    window.Alpine.data('reimbursementsPage', reimbursements);
    window.Alpine.data('detailsPage', details);
    window.Alpine.data('wizardPage', wizard);
};

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
