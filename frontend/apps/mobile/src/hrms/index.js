import AttendanceScreen from './AttendanceScreen.js';
import DashboardScreen from './DashboardScreen.js';
import DocumentsScreen from './DocumentsScreen.js';
import EmployeesScreen from './EmployeesScreen.js';
import ExpenseScreen from './ExpenseScreen.js';
import HrmsSettingsScreen from './HrmsSettingsScreen.js';
import LeaveScreen from './LeaveScreen.js';
import OnboardingScreen from './OnboardingScreen.js';
import OrganizationScreen from './OrganizationScreen.js';
import PayrollScreen from './PayrollScreen.js';
import PayslipsScreen from './PayslipsScreen.js';
import PerformanceScreen from './PerformanceScreen.js';
import ProfileScreen from './ProfileScreen.js';
import RecruitmentScreen from './RecruitmentScreen.js';
import ReportsScreen from './ReportsScreen.js';
import SeparationScreen from './SeparationScreen.js';
import ShiftsScreen from './ShiftsScreen.js';
import TrainingScreen from './TrainingScreen.js';

/** Navigation label (see packages/navigation) -> HRMS screen component. */
export const hrmsScreens = {
    'HRMS Dashboard': DashboardScreen,
    'HRMS Organization': OrganizationScreen,
    'HRMS Employees': EmployeesScreen,
    'HRMS Recruitment': RecruitmentScreen,
    'HRMS Onboarding': OnboardingScreen,
    'HRMS Attendance': AttendanceScreen,
    'HRMS Shifts': ShiftsScreen,
    'HRMS Payroll': PayrollScreen,
    'HRMS Payslips': PayslipsScreen,
    'HRMS Expenses': ExpenseScreen,
    'HRMS Performance': PerformanceScreen,
    'HRMS Training': TrainingScreen,
    'HRMS Documents': DocumentsScreen,
    'HRMS Separation': SeparationScreen,
    'HRMS Leave': LeaveScreen,
    'HRMS Reports': ReportsScreen,
    'HRMS Settings': HrmsSettingsScreen,
    'HRMS Profile': ProfileScreen,
};
