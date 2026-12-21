// resources/js/components/app-sidebar.tsx
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from '@/components/ui/sidebar';
import { Link, usePage } from '@inertiajs/react';
import {
  LayoutGrid,
  Building2,
  ListTodo,
  Database,
  Banknote,
  BarChart,
  Folder,
  Calendar,
  FileText,
  FileSpreadsheet,
  Receipt,
  ReceiptText,
  Shield,
  Laptop,
  Globe,
  Clock,
  ClipboardCheck,
  LifeBuoy,
} from 'lucide-react';
import AppLogo from './app-logo';
import { useEffect, useState, useRef } from 'react';
import type { PageProps as InertiaPageProps } from '@inertiajs/core';

interface Client {
  id?: number;
  client_name?: string;
  short_name: string;
  slug: string;
  route_slug: string;
  color?: string;
}

interface AuthUser {
  id?: number;
  name?: string;
  email?: string;
  is_super_admin?: boolean;
  roles?: string[];
  permissions?: string[];
  clients?: Client[];
}

interface CustomPageProps extends InertiaPageProps {
  auth?: {
    user?: AuthUser;
  };
}

interface MenuItem {
  title: string;
  href?: string;
  icon?: any;
  children?: MenuItem[];
}

export function AppSidebar() {
  const page = usePage<CustomPageProps>();
  const user = page.props.auth?.user;

  const [menuItems, setMenuItems] = useState<MenuItem[]>([]);
  const prevUserRef = useRef<AuthUser | undefined>(undefined);

  useEffect(() => {
    if (!user) {
      setMenuItems([]);
      return;
    }

    // Only rebuild if user data actually changed
    if (user === prevUserRef.current) return;
    prevUserRef.current = user;

    const userRoles = user.roles || [];
    const userPermissions = user.permissions || [];
    const hasRole = (role: string) => userRoles.includes(role);
    const isHrManager = hasRole('HR Manager') || userRoles.some(r => r.toLowerCase().includes('hr') || r.toLowerCase().includes('payroll'));
    const isReceiptStaff = hasRole('Receipt Manager') || 
                           hasRole('Receipt Officer') || 
                           userRoles.some(r => r.toLowerCase().includes('receipt'));

    const can = (perm: string) => Boolean(
      user.is_super_admin || 
      userPermissions.includes(perm) ||
      (isReceiptStaff && (perm === 'view receipts' || perm === 'manage receipts')) ||
      (isHrManager && (perm === 'manage payroll columns' || perm === 'view payroll'))
    );
    const items: MenuItem[] = [];

    if (can('view dashboard')) {
      items.push({ title: 'Dashboard', href: '/dashboard', icon: LayoutGrid });
    }

    if (can('view clients')) {
      items.push({ title: 'Clients', href: '/clients', icon: Building2 });
    }

    if (can('view bankcodes')) {
      items.push({ title: 'BankCodes', href: '/bankcodes', icon: ListTodo });
    }

    if (can('view receipts') || can('manage receipts') || isReceiptStaff) {
      items.push({ title: 'Receipts', href: '/receipts', icon: ReceiptText });
    }

    if (can('view attendance')) {
      items.push({ title: 'Attendance', href: '/attendance', icon: Clock });
    }

    if (user.is_super_admin || isHrManager || can('view documents') || can('view contracts') || can('view database')) {
      items.push({ title: 'Documents', href: '/documents', icon: FileText });
    }

    if (user.is_super_admin || isHrManager || can('view complaints') || can('view hr audit') || hasRole('HR Officer')) {
      items.push({ title: 'Complaints', href: '/complaints', icon: LifeBuoy });
    }

    if (can('view database') || can('view employees')) {
      items.push({
        title: 'Database',
        icon: Database,
        children: [
          { title: 'Employee Portal', href: '/employeeportal' },
          { title: 'Employee Contact', href: '/employeecontact' },
          { title: 'Ghana Card', href: '/ghana-card' },
          { title: 'General Pin Code', href: '/employeepincode' },
          { title: 'Twillium Pin Code', href: '/twelliumpincode' },
          { title: 'Twillium Accra 2', href: '/twelliumaccra2' },
          { title: 'Twellium Billing Compare', href: '/twelliumpay/billing-compare' },
          { title: 'Archive', href: '/employeearchived' },
        ],
      });
    }

    if (can('view ssnit') || can('view bank details') || can('view petra')) {
      items.push({
        title: 'SSNIT & BANK',
        icon: Banknote,
        children: [
          { title: 'Bank Details', href: '/bankdetails' },
          { title: 'Tier1/SSNIT Details', href: '/ssnitdetails' },
          { title: 'Tier2/PETRA Details', href: '/petradetails' },
          { title: 'Ghana Card', href: '/ghana-card' },
        ],
      });
    }

    if (can('view hr audit') || can('view audit')) {
      items.push({
        title: 'HR Audit',
        icon: ClipboardCheck,
        children: [
          { title: 'Bank Audit', href: '/hr-audit/bank' },
          { title: 'SSNIT Audit', href: '/hr-audit/ssnit' },
          { title: 'PETRA Audit', href: '/hr-audit/petra' },
          { title: 'Contacts Audit', href: '/hr-audit/contacts' },
          { title: 'Ghana Card Audit', href: '/ghana-card' },
          { title: 'New Joiners', href: '/hr-audit/new-joiners' },
          { title: 'Exited Staff', href: '/hr-audit/exited-staff' },
          { title: 'Melcom Basic', href: '/hr-audit/melcom-basic' },
        ],
      });
    }

    if (can('view performance')) {
      items.push({
        title: 'Performance Tracker',
        icon: BarChart,
        children: [{ title: 'Performance', href: '/performance' }],
      });
    }

    if (can('view kpi') || can('draft kpi') || can('approve kpi') || can('manage kpi permissions') || isHrManager || Boolean((user as any)?.is_supervisor_or_hod)) {
      items.push({
        title: 'In-House KPIs',
        icon: ClipboardCheck,
        href: '/inhouse-kpi',
      });
    }

    if (can('view leave')) {
      items.push({
        title: 'Leave System',
        icon: Calendar,
        children: [
          { title: 'Leave Applications', href: '/leave-applications' },
          { title: 'Employee Leaves', href: '/employee-leaves' },
        ],
      });
    }

    if (can('view assets') || can('view it assets') || user.is_super_admin) {
      items.push({
        title: 'IT Assets',
        icon: Laptop,
        children: [
          { title: 'Assets List', href: '/it-assets' },
          { title: 'Archived Assets', href: '/it-assets/archived' },
        ],
      });
    }

    if (can('view contracts')) {
      const clients = user.clients || [];

      const contractChildren: MenuItem[] = [
        {
          title: 'Melcom',
          children: [
            { title: 'Contracts', href: '/contracts' },
            { title: 'Renewals', href: '/contract_renewals' },
          ],
        },
      ];

      clients.forEach(c => {
        if (c.route_slug === 'melcom' || c.short_name?.toLowerCase() === 'melcom') return;
        contractChildren.push({
          title: c.short_name || c.client_name || c.slug,
          children: [
            { title: 'Contracts', href: `/${c.route_slug}/contracts` },
            { title: 'Renewals', href: `/${c.route_slug}/contract-renewals` },
          ],
        });
      });

      items.push({
        title: 'CONTRACT',
        icon: Folder,
        children: contractChildren,
      });
    }

    // DYNAMIC CLIENT SECTIONS
    const clients = user.clients || [];

    if (clients.length > 0) {
      const salaryItems = clients.map(c => ({
        title: c.short_name || c.client_name || c.slug,
        href: `/${c.route_slug}pay`,
      }));

      const ssnitItems = clients.map(c => ({
        title: c.short_name || c.client_name || c.slug,
        href: `/${c.route_slug}ssnitpay`,
      }));

      const petraItems = clients.map(c => ({
        title: c.short_name || c.client_name || c.slug,
        href: `/${c.route_slug}petrapay`,
      }));

      const payslipItems = clients.map(c => ({
        title: c.short_name || c.client_name || c.slug,
        href: `/payslips/${c.route_slug}`,
      }));

      const graItems = clients.map(c => ({
        title: c.short_name || c.client_name || c.slug,
        href: `/${c.route_slug}stat`,
      }));

      if (can('view payroll')) {
        const salaryMenuChildren = [...salaryItems];
        if (can('manage payroll columns') || isHrManager || user.is_super_admin) {
          salaryMenuChildren.unshift({
            title: '⚙ Manage Payroll Columns',
            href: '/admin/payroll-columns',
          });
        }
        salaryMenuChildren.unshift({
          title: '📊 Headcount (Monthly & Yearly)',
          href: '/payroll-headcount',
        });
        items.push({ title: 'Salary Payment', icon: FileText, children: salaryMenuChildren });
      }
      if (can('view ssnit')) {
        items.push({ title: 'SSNIT Payment', icon: FileSpreadsheet, children: ssnitItems });
      }
      if (can('view petra')) {
        items.push({ title: 'PETRA Payment', icon: FileSpreadsheet, children: petraItems });
      }
      if (can('view payslips')) {
        items.push({ title: 'Payslips', icon: Receipt, children: payslipItems });
      }
      if (can('view gra')) {
        items.push({
          title: 'GRA',
          icon: FileSpreadsheet,
          children: [
            { title: '★ GRA PAYE Portal', href: '/paye-portal' },
            ...graItems,
          ],
        });
      }
    } else if (can('view payroll') || can('manage payroll columns') || isHrManager) {
      items.push({
        title: 'Salary Payment',
        icon: FileText,
        children: [
          {
            title: '📊 Headcount (Monthly & Yearly)',
            href: '/payroll-headcount',
          },
          {
            title: '⚙ Manage Payroll Columns',
            href: '/admin/payroll-columns',
          },
        ],
      });
    }

    // TRANSSION BFA SECTION
    if (can('view transsion bfa')) {
      items.push({
        title: 'Transsion BFA',
        icon: Globe,
        children: [
          { title: 'Employee Database', href: '/employeeportal?client=Transsion%20BFA' },
          { title: 'Employee Contact Details', href: '/transsion-bfa/contacts' },
          { title: 'General PIN Code', href: '/transsion-bfa/pins' },
          { title: 'Archived Employees', href: '/employeearchived' },
          { title: 'National ID', href: '/transsion-bfa/national-id' },
          { title: 'Contracts', href: '/transsion-bfa/contracts' },
          { title: 'HR Audit', href: '/transsion-bfa/hr-audit' },
          { title: 'Contract Renewals', href: '/transsion-bfa/contract-renewals' },
          { title: 'Salary Payment', href: '/transsion-bfapay' },
          { title: 'Payroll Summary', href: '/transsion-bfa' },
          { title: 'Bank Details', href: '/transsion-bfa/bank' },
          { title: 'IUTS & TPA', href: '/transsion-bfa/iuts-tpa' },
          { title: 'DN13', href: '/transsion-bfa/dn13' },
        ],
      });
    }

    // BUNGE WEST AFRICA SECTION
    if (can('view bunge')) {
      items.push({
        title: 'Bunge West Africa',
        icon: Globe,
        children: [
          { title: 'Bunge Ghana', href: '/bungepay' },
          { title: 'CIV Bunge', href: '/civ-bunge' },
          { title: 'Togo Bunge', href: '/togo-bunge' },
          { title: 'Benin Bunge', href: '/benin-bunge' },
        ],
      });
    }

    if (can('manage users') || can('manage payroll columns') || isHrManager || user.is_super_admin) {
      const adminChildren: MenuItem[] = [];
      if (can('manage users') || user.is_super_admin) {
        adminChildren.push({ title: 'Users', href: '/admin/users' });
        adminChildren.push({ title: 'Roles & Permissions', href: '/admin/roles' });
      }
      adminChildren.push({ title: 'Manage Payroll Columns', href: '/admin/payroll-columns' });

      items.push({
        title: can('manage users') || user.is_super_admin ? 'Admin Management' : 'Payroll Management',
        icon: Shield,
        children: adminChildren,
      });
    }

    setMenuItems(items);
  }, [user]);

  // Guest view
  if (!user) {
    return (
      <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
          <SidebarMenu>
            <SidebarMenuItem>
              <SidebarMenuButton size="lg" asChild>
                <Link href="/dashboard" prefetch>
                  <AppLogo />
                </Link>
              </SidebarMenuButton>
            </SidebarMenuItem>
          </SidebarMenu>
        </SidebarHeader>
        <SidebarContent />
        <SidebarFooter>
          <NavUser />
        </SidebarFooter>
      </Sidebar>
    );
  }

  return (
    <Sidebar collapsible="icon" variant="inset">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" asChild>
              <Link href="/dashboard" prefetch>
                <AppLogo />
              </Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <SidebarContent>
        <SidebarMenu>
          <NavMain
            items={menuItems}
            itemClassName="mb-2"
            buttonClassName="text-sm font-medium"
            subClassName=""
            subItemClassName=""
            subButtonClassName="text-xs"
          />
        </SidebarMenu>
      </SidebarContent>

      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
    </Sidebar>
  );
}
