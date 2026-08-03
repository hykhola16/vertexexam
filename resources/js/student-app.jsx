import './bootstrap';
import { createRoot } from 'react-dom/client';
import StudentApp from './student/app/StudentAppRoot';

const container = document.getElementById('student-app');

if (container) {
    createRoot(container).render(<StudentApp />);
}
