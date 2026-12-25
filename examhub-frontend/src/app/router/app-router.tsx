import { createBrowserRouter, Navigate } from 'react-router';
import { lazy, Suspense } from 'react';
import { RouterErrorPage } from '@/widgets/layouts/RouterErrorPage';

const Landing = lazy(() => import('@/app/providers/route-pages/public/Landing').then(m => ({ default: m.Landing })));
const Login = lazy(() => import('@/app/providers/route-pages/auth/LoginPage').then(m => ({ default: m.LoginPage })));
const Register = lazy(() => import('@/app/providers/route-pages/auth/RegisterPage').then(m => ({ default: m.RegisterPage })));
const ExamTakingPreview = lazy(() => import('@/pages/student/ExamTakingPreview').then(m => ({ default: m.ExamTakingPreview })));

const StudentLayout = lazy(() => import('@/app/providers/role-layouts').then(m => ({ default: m.StudentLayout })));
const StudentDashboard = lazy(() => import('@/app/providers/student-dashboard-page').then(m => ({ default: m.StudentDashboardPage })));
const StudentExams = lazy(() => import('@/app/providers/route-pages/student/StudentExams').then(m => ({ default: m.StudentExams })));
const StudentResults = lazy(() => import('@/app/providers/route-pages/student/StudentResults').then(m => ({ default: m.StudentResults })));
const StudentClasses = lazy(() => import('@/app/providers/route-pages/student/StudentClasses').then(m => ({ default: m.StudentClasses })));
const StudentProfile = lazy(() => import('@/app/providers/route-pages/student/StudentProfile').then(m => ({ default: m.StudentProfile })));
const TakeExam = lazy(() => import('@/app/providers/route-pages/student/TakeExam').then(m => ({ default: m.TakeExam })));
const AdaptiveExam = lazy(() => import('@/pages/student/AdaptiveExam').then(m => ({ default: m.AdaptiveExam })));

const TeacherLayout = lazy(() => import('@/app/providers/role-layouts').then(m => ({ default: m.TeacherLayout })));
const TeacherDashboard = lazy(() => import('@/app/providers/teacher-dashboard-page').then(m => ({ default: m.TeacherDashboardPage })));
const TeacherExams = lazy(() => import('@/app/providers/route-pages/teacher/TeacherExams').then(m => ({ default: m.TeacherExams })));
const TeacherClasses = lazy(() => import('@/app/providers/route-pages/teacher/TeacherClasses').then(m => ({ default: m.TeacherClasses })));
const TeacherGrade = lazy(() => import('@/app/providers/route-pages/teacher/TeacherGrade').then(m => ({ default: m.TeacherGrade })));
const TeacherProfile = lazy(() => import('@/app/providers/route-pages/teacher/TeacherProfile').then(m => ({ default: m.TeacherProfile })));
const TeacherAnalytics = lazy(() => import('@/pages/teacher/TeacherAnalytics').then(m => ({ default: m.TeacherAnalytics })));
const TeacherAdaptive = lazy(() => import('@/pages/teacher/TeacherAdaptive').then(m => ({ default: m.TeacherAdaptive })));
const TeacherViolationCases = lazy(() => import('@/app/providers/route-pages/teacher/TeacherViolationCases').then(m => ({ default: m.TeacherViolationCases })));
const TeacherTools = lazy(() => import('@/app/providers/route-pages/teacher/TeacherToolsPage').then(m => ({ default: m.TeacherToolsPage })));

const AdminLayout = lazy(() => import('@/app/providers/role-layouts').then(m => ({ default: m.AdminLayout })));
const AdminDashboard = lazy(() => import('@/app/providers/admin-dashboard-page').then(m => ({ default: m.AdminDashboardPage })));
const AdminExams = lazy(() => import('@/app/providers/route-pages/admin/AdminExams').then(m => ({ default: m.AdminExams })));
const AdminResults = lazy(() => import('@/app/providers/route-pages/admin/AdminResults').then(m => ({ default: m.AdminResults })));
const AdminReports = lazy(() => import('@/app/providers/route-pages/admin/AdminReports').then(m => ({ default: m.AdminReports })));
const AdminUsers = lazy(() => import('@/app/providers/route-pages/admin/AdminUsers').then(m => ({ default: m.AdminUsers })));
const AdminClasses = lazy(() => import('@/app/providers/route-pages/admin/AdminClasses').then(m => ({ default: m.AdminClasses })));
const AdminViolations = lazy(() => import('@/pages/admin/AdminViolations').then(m => ({ default: m.AdminViolations })));
const AdminProfile = lazy(() => import('@/app/providers/route-pages/admin/AdminProfile').then(m => ({ default: m.AdminProfile })));
const AdminApiReference = lazy(() => import('@/pages/admin/AdminApiReference').then(m => ({ default: m.AdminApiReference })));
const AdminTools = lazy(() => import('@/app/providers/route-pages/admin/AdminToolsPage').then(m => ({ default: m.AdminToolsPage })));

function Loading() {
  return null;
}

export function createAppRouter() {
  return createBrowserRouter([
    { path: '/', Component: Landing, errorElement: <RouterErrorPage /> },
    { path: '/login', Component: Login, errorElement: <RouterErrorPage /> },
    { path: '/register', Component: Register, errorElement: <RouterErrorPage /> },
    { path: '/preview/take-exam', Component: ExamTakingPreview, errorElement: <RouterErrorPage /> },
    {
      path: '/student',
      Component: () => <Suspense fallback={<Loading />}><StudentLayout /></Suspense>,
      errorElement: <RouterErrorPage />,
      children: [
        { index: true, Component: StudentDashboard },
        { path: 'exams', Component: StudentExams },
        { path: 'results', Component: StudentResults },
        { path: 'classes', Component: StudentClasses },
        { path: 'profile', Component: StudentProfile },
        { path: 'take-exam/:examId', Component: TakeExam },
        { path: 'adaptive/:examId', Component: AdaptiveExam },
      ],
    },
    {
      path: '/teacher',
      Component: () => <Suspense fallback={<Loading />}><TeacherLayout /></Suspense>,
      errorElement: <RouterErrorPage />,
      children: [
        { index: true, Component: TeacherDashboard },
        { path: 'exams', Component: TeacherExams },
        { path: 'classes', Component: TeacherClasses },
        { path: 'grade', Component: TeacherGrade },
        { path: 'analytics', Component: TeacherAnalytics },
        { path: 'adaptive', Component: TeacherAdaptive },
        { path: 'tools', Component: TeacherTools },
        { path: 'violation-cases', Component: TeacherViolationCases },
        { path: 'profile', Component: TeacherProfile },
      ],
    },
    {
      path: '/admin',
      Component: () => <Suspense fallback={<Loading />}><AdminLayout /></Suspense>,
      errorElement: <RouterErrorPage />,
      children: [
        { index: true, Component: AdminDashboard },
        { path: 'users', Component: AdminUsers },
        { path: 'exams', Component: AdminExams },
        { path: 'classes', Component: AdminClasses },
        { path: 'results', Component: AdminResults },
        { path: 'violations', Component: AdminViolations },
        { path: 'reports', Component: AdminReports },
        { path: 'tools', Component: AdminTools },
        { path: 'api', Component: AdminApiReference },
        { path: 'profile', Component: AdminProfile },
      ],
    },
    { path: '*', element: <Navigate to="/" replace /> },
  ]);
}
