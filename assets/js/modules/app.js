import { initLogin } from '../admin/login.js';
import { initNavigation } from '../admin/navigation.js';
import { initDashboard } from '../admin/dashboard.js';
import { initAttendance } from '../admin/attendance.js';
import { initMonitoring } from '../admin/monitoring.js';
import { initProfile } from '../admin/profile.js';
import { initReports } from '../admin/reports.js';
import { initSettings } from '../admin/settings.js';
import { initNotifications } from '../admin/notifications.js';
import { initAttendanceQr } from '../admin/qr.js';
import { initResponsiveTables } from '../shared/responsive-tables.js';

function moveProfileModal() {
    const modalTarget = document.getElementById('feature-modals');
    const profile = document.getElementById('profileModal');
    if (profile && modalTarget) modalTarget.appendChild(profile);
}

function initApp() {
    if (document.getElementById('loginForm')) {
        initLogin();
        return;
    }
    moveProfileModal();
    document.getElementById('app-layout').style.display = 'flex';
    initNotifications();
    initNavigation();
    initResponsiveTables();
    initAttendance();
    initDashboard();
    initMonitoring();
    initReports();
    initSettings();
    initProfile();
    initAttendanceQr();
}

document.addEventListener('DOMContentLoaded', initApp);
