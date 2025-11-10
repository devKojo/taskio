<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/vue3';
import { SchoolIcon, Users, WorkflowIcon } from 'lucide-vue-next';
import AppLogo from './AppLogo.vue';
import { index as users } from '@/routes/users';
import { index as classGroup } from '@/routes/classes';
import { index as enrolment } from '@/routes/enrolment';
import { index as assignment } from '@/routes/assignments';

const mainNavItems: NavItem[] = [
    // {
    //     title: 'Dashboard',
    //     href: dashboard(),
    //     icon: LayoutGrid,
    // },
    {
        title: 'Student',
        href: users().url,
        icon: Users,
    },
    {
        title: 'Assignment',
        href: assignment().url,
        icon: WorkflowIcon,
    },

    {
        title: 'Class',
        href: classGroup().url,
        icon: SchoolIcon,
    },
    {
        title: 'Enrolment',
        href: enrolment().url,
        icon: SchoolIcon,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
