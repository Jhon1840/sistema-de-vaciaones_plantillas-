<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    FileSpreadsheet,
    LayoutGrid,
    Shield,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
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
import type { NavItem } from '@/types';

const page = usePage<{ auth: { permissions: string[] } }>();
const can = (permission: string) =>
    page.props.auth.permissions.includes(permission);
const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Inicio',
        href: dashboard(),
        icon: LayoutGrid,
    },
    ...(can('payroll.view')
        ? [
              {
                  title: 'Planillas mensuales',
                  href: '/admin/payroll',
                  icon: FileSpreadsheet,
              },
          ]
        : []),
    ...(can('employees.view') || can('employees.create')
        ? [
              {
                  title: 'Empleados',
                  href: can('employees.view')
                      ? '/admin/employees'
                      : '/admin/employees/create',
                  icon: Users,
              },
          ]
        : []),
    ...(can('leave.view')
        ? [{ title: 'Ausencias', href: '/admin/leave', icon: CalendarDays }]
        : []),
    ...(can('employees.import')
        ? [
              {
                  title: 'Importar empleados',
                  href: '/admin/employees/import',
                  icon: FileSpreadsheet,
              },
          ]
        : []),
    ...(can('access.manage')
        ? [{ title: 'Roles y permisos', href: '/admin/access', icon: Shield }]
        : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-sidebar-border">
        <SidebarHeader class="border-b border-sidebar-border">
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

        <SidebarFooter class="border-t border-sidebar-border">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
