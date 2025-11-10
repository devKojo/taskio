<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import {
    AcademicCapIcon,
    UserGroupIcon,
    DocumentTextIcon,
    ClockIcon,
    CheckCircleIcon,
    ExclamationTriangleIcon,
    ArrowTrendingUpIcon,
    CalendarIcon
} from '@heroicons/vue/24/outline';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard()?.url,
    },
];

// Mock data - replace with actual data from your backend
const stats = {
    totalStudents: 1247,
    totalAssignments: 89,
    pendingSubmissions: 23,
    averageGrade: 84.5,
    upcomingDeadlines: 5,
    activeClasses: 12
};

const recentActivities = [
    { id: 1, action: 'Assignment submitted', user: 'John Smith', course: 'Mathematics 101', time: '2 hours ago', type: 'submission' },
    { id: 2, action: 'Grade updated', user: 'Sarah Johnson', course: 'Computer Science', time: '4 hours ago', type: 'grading' },
    { id: 3, action: 'New student enrolled', user: 'Michael Chen', course: 'Physics 201', time: '1 day ago', type: 'enrollment' },
    { id: 4, action: 'Assignment created', user: 'Dr. Wilson', course: 'Chemistry Lab', time: '1 day ago', type: 'assignment' },
];

const upcomingDeadlines = [
    { id: 1, title: 'Linear Algebra Homework', course: 'Mathematics 301', dueDate: '2023-12-15', students: 45 },
    { id: 2, title: 'Programming Project', course: 'Computer Science 101', dueDate: '2023-12-18', students: 67 },
    { id: 3, title: 'Research Paper', course: 'English Literature', dueDate: '2023-12-20', students: 32 },
];

const getActivityIcon = (type: string) => {
    switch (type) {
        case 'submission': return DocumentTextIcon;
        case 'grading': return CheckCircleIcon;
        case 'enrollment': return UserGroupIcon;
        case 'assignment': return AcademicCapIcon;
        default: return ClockIcon;
    }
};

const getActivityColor = (type: string) => {
    switch (type) {
        case 'submission': return 'text-blue-500 bg-blue-100 dark:bg-blue-900';
        case 'grading': return 'text-green-500 bg-green-100 dark:bg-green-900';
        case 'enrollment': return 'text-purple-500 bg-purple-100 dark:bg-purple-900';
        case 'assignment': return 'text-amber-500 bg-amber-100 dark:bg-amber-900';
        default: return 'text-gray-500 bg-gray-100 dark:bg-gray-900';
    }
};
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-6">
            <!-- Welcome Header -->
            <div class="flex flex-col gap-2">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
                    Welcome back, Admin!
                </h1>
                <p class="text-gray-600 dark:text-gray-400">
                    Here's what's happening with your institution today.
                </p>
            </div>

            <!-- Stats Grid -->
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <!-- Total Students -->
                <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Total Students</p>
                            <p class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">{{ stats.totalStudents }}</p>
                        </div>
                        <div class="rounded-full bg-blue-100 p-3 dark:bg-blue-900">
                            <UserGroupIcon class="h-6 w-6 text-blue-600 dark:text-blue-400" />
                        </div>
                    </div>
                    <div class="mt-4 flex items-center text-sm text-green-600 dark:text-green-400">
                        <ArrowTrendingUpIcon class="h-4 w-4 mr-1" />
                        <span>+12% from last month</span>
                    </div>
                </div>

                <!-- Total Assignments -->
                <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Active Assignments</p>
                            <p class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">{{ stats.totalAssignments }}</p>
                        </div>
                        <div class="rounded-full bg-green-100 p-3 dark:bg-green-900">
                            <DocumentTextIcon class="h-6 w-6 text-green-600 dark:text-green-400" />
                        </div>
                    </div>
                    <div class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                        Across {{ stats.activeClasses }} classes
                    </div>
                </div>

                <!-- Pending Submissions -->
                <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Pending Submissions</p>
                            <p class="mt-1 text-3xl font-semibold text-gray-900 dark:text-white">{{ stats.pendingSubmissions }}</p>
                        </div>
                        <div class="rounded-full bg-amber-100 p-3 dark:bg-amber-900">
                            <ClockIcon class="h-6 w-6 text-amber-600 dark:text-amber-400" />
                        </div>
                    </div>
                    <div class="mt-4 flex items-center text-sm text-amber-600 dark:text-amber-400">
                        <ExclamationTriangleIcon class="h-4 w-4 mr-1" />
                        <span>Requires attention</span>
                    </div>
                </div>
            </div>

            <!-- Main Content Grid -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- Recent Activity -->
                <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Recent Activity</h2>
                        <button class="text-sm text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                            View all
                        </button>
                    </div>
                    <div class="space-y-4">
                        <div
                            v-for="activity in recentActivities"
                            :key="activity.id"
                            class="flex items-start space-x-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            <div :class="['rounded-full p-2', getActivityColor(activity.type)]">
                                <component
                                    :is="getActivityIcon(activity.type)"
                                    class="h-4 w-4"
                                />
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white">
                                    {{ activity.action }}
                                </p>
                                <p class="text-sm text-gray-600 dark:text-gray-400">
                                    {{ activity.user }} • {{ activity.course }}
                                </p>
                            </div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                {{ activity.time }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upcoming Deadlines -->
                <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Upcoming Deadlines</h2>
                        <button class="text-sm text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300">
                            View calendar
                        </button>
                    </div>
                    <div class="space-y-4">
                        <div
                            v-for="deadline in upcomingDeadlines"
                            :key="deadline.id"
                            class="flex items-center justify-between p-4 rounded-lg border border-gray-100 dark:border-gray-600 hover:border-blue-200 dark:hover:border-blue-700 transition-colors"
                        >
                            <div class="flex items-center space-x-3">
                                <div class="rounded-full bg-red-100 p-2 dark:bg-red-900">
                                    <CalendarIcon class="h-4 w-4 text-red-600 dark:text-red-400" />
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-gray-900 dark:text-white">
                                        {{ deadline.title }}
                                    </p>
                                    <p class="text-sm text-gray-600 dark:text-gray-400">
                                        {{ deadline.course }}
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-medium text-gray-900 dark:text-white">
                                    {{ new Date(deadline.dueDate).toLocaleDateString() }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ deadline.students }} students
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-6">Quick Actions</h2>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <button class="flex flex-col items-center justify-center p-4 rounded-lg border border-gray-200 dark:border-gray-600 hover:border-blue-300 dark:hover:border-blue-600 hover:bg-blue-50 dark:hover:bg-blue-900/20 transition-colors">
                        <DocumentTextIcon class="h-8 w-8 text-blue-600 dark:text-blue-400 mb-2" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Create Assignment</span>
                    </button>
                    <button class="flex flex-col items-center justify-center p-4 rounded-lg border border-gray-200 dark:border-gray-600 hover:border-green-300 dark:hover:border-green-600 hover:bg-green-50 dark:hover:bg-green-900/20 transition-colors">
                        <UserGroupIcon class="h-8 w-8 text-green-600 dark:text-green-400 mb-2" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Manage Students</span>
                    </button>
                    <button class="flex flex-col items-center justify-center p-4 rounded-lg border border-gray-200 dark:border-gray-600 hover:border-purple-300 dark:hover:border-purple-600 hover:bg-purple-50 dark:hover:bg-purple-900/20 transition-colors">
                        <AcademicCapIcon class="h-8 w-8 text-purple-600 dark:text-purple-400 mb-2" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">View Classes</span>
                    </button>
                    <button class="flex flex-col items-center justify-center p-4 rounded-lg border border-gray-200 dark:border-gray-600 hover:border-amber-300 dark:hover:border-amber-600 hover:bg-amber-50 dark:hover:bg-amber-900/20 transition-colors">
                        <CheckCircleIcon class="h-8 w-8 text-amber-600 dark:text-amber-400 mb-2" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Grade Submissions</span>
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
