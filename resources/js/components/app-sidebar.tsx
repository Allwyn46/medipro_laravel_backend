import * as React from "react";
import { usePage } from "@inertiajs/react";

import { NavDocuments } from "@/components/nav-documents";
import { NavMain } from "@/components/nav-main";
import { NavSecondary } from "@/components/nav-secondary";
import { NavUser } from "@/components/nav-user";
import { BrandLogo } from "@/components/brand-logo";
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from "@/components/ui/sidebar";
import {
    LayoutDashboardIcon,
    ListIcon,
    ChartBarIcon,
    FolderIcon,
    UsersIcon,
    CameraIcon,
    FileTextIcon,
    Settings2Icon,
    CircleHelpIcon,
    SearchIcon,
    DatabaseIcon,
    FileChartColumnIcon,
    FileIcon,
    CommandIcon,
    StethoscopeIcon,
    CalendarIcon,
    PackageIcon,
    PillIcon,
} from "lucide-react";
import { index as inventoryIndex } from "@/actions/App/Http/Controllers/InventoryController";
import { index as dispensaryIndex } from "@/actions/App/Http/Controllers/DispensaryController";

const data = {
    user: {
        name: "Clinic Administrator",
        email: "admin@medipro.com",
        avatar: "/avatars/shadcn.jpg",
    },
    navMain: [
        {
            title: "Dashboard",
            url: "/dashboard",
            icon: <LayoutDashboardIcon />,
        },
        {
            title: "OPD Desk",
            url: "/opd",
            icon: <StethoscopeIcon />,
        },
        {
            title: "Pipeline",
            url: "/pipeline",
            icon: <ListIcon />,
        },
        {
            title: "Patients",
            url: "/leads",
            icon: <ChartBarIcon />,
        },
        {
            title: "Appointments",
            url: "/appointments",
            icon: <CalendarIcon />,
        },
        // {
        //     title: "Projects",
        //     url: "#",
        //     icon: <FolderIcon />,
        // },
        // {
        //     title: "Team",
        //     url: "#",
        //     icon: <UsersIcon />,
        // },
    ],
    // navClouds: [
    //     {
    //         title: "Capture",
    //         icon: <CameraIcon />,
    //         isActive: true,
    //         url: "#",
    //         items: [
    //             {
    //                 title: "Active Proposals",
    //                 url: "#",
    //             },
    //             {
    //                 title: "Archived",
    //                 url: "#",
    //             },
    //         ],
    //     },
    //     {
    //         title: "Proposal",
    //         icon: <FileTextIcon />,
    //         url: "#",
    //         items: [
    //             {
    //                 title: "Active Proposals",
    //                 url: "#",
    //             },
    //             {
    //                 title: "Archived",
    //                 url: "#",
    //             },
    //         ],
    //     },
    //     {
    //         title: "Prompts",
    //         icon: <FileTextIcon />,
    //         url: "#",
    //         items: [
    //             {
    //                 title: "Active Proposals",
    //                 url: "#",
    //             },
    //             {
    //                 title: "Archived",
    //                 url: "#",
    //             },
    //         ],
    //     },
    // ],
    // navSecondary: [
    //     {
    //         title: "Settings",
    //         url: "#",
    //         icon: <Settings2Icon />,
    //     },
    //     {
    //         title: "Get Help",
    //         url: "#",
    //         icon: <CircleHelpIcon />,
    //     },
    //     {
    //         title: "Search",
    //         url: "#",
    //         icon: <SearchIcon />,
    //     },
    // ],
    // documents: [
    //     {
    //         name: "Data Library",
    //         url: "#",
    //         icon: <DatabaseIcon />,
    //     },
    //     {
    //         name: "Reports",
    //         url: "#",
    //         icon: <FileChartColumnIcon />,
    //     },
    //     {
    //         name: "Word Assistant",
    //         url: "#",
    //         icon: <FileIcon />,
    //     },
    // ],
};
export function AppSidebar({ ...props }: React.ComponentProps<typeof Sidebar>) {
    const { auth } = usePage().props as unknown as {
        auth?: {
            user?: { role?: string; name?: string; email?: string };
            doctor?: { name?: string; specialty?: string };
            role?: string;
        };
    };

    const role = auth?.user?.role || auth?.role || "doctor";
    const isAdmin = role === "admin";
    const isReceptionist = role === "receptionist";
    const isInventoryManager = role === "inventory_manager";
    const isDispensaryStaff = role === "inventory_staff";
    const isInventoryRole = isInventoryManager || isDispensaryStaff;
    const roleSubtitle = isInventoryManager
        ? "Inventory Manager"
        : isDispensaryStaff
          ? "Prescription Dispensary"
          : isReceptionist
            ? "Front Desk & OPD Reception"
            : "Clinic Administrator";

    const displayName =
        auth?.doctor?.name || auth?.user?.name || "Clinic Staff";
    const displayEmail =
        auth?.doctor?.specialty ||
        (isAdmin || isInventoryRole || isReceptionist
            ? roleSubtitle
            : auth?.user?.email || "staff@medipro.com");

    const currentUser = {
        name: displayName,
        email: displayEmail,
        avatar: "/avatars/shadcn.jpg",
    };

    const navGroups = React.useMemo(() => {
        const clinicalGroup = {
            label: "Clinic & Patients",
            items: data.navMain,
        };
        const inventoryItem = {
            title: "Inventory",
            url: inventoryIndex.url(),
            icon: <PackageIcon />,
        };
        const dispensaryItem = {
            title: "Dispensary",
            url: dispensaryIndex.url(),
            icon: <PillIcon />,
        };
        const analyticsGroup = {
            label: "Analytics",
            items: [
                {
                    title: "Reports",
                    url: "/reports",
                    icon: <FileChartColumnIcon />,
                },
            ],
        };

        if (isInventoryManager) {
            return [
                {
                    label: "Pharmacy & Inventory",
                    items: [inventoryItem],
                },
            ];
        }

        if (isDispensaryStaff) {
            return [
                {
                    label: "Pharmacy & Inventory",
                    items: [dispensaryItem],
                },
            ];
        }

        if (isReceptionist) {
            return [
                {
                    label: "Clinic & Patients",
                    items: data.navMain.filter(
                        (item) => item.title !== "Pipeline",
                    ),
                },
            ];
        }

        if (!isAdmin) {
            return [clinicalGroup];
        }

        return [
            clinicalGroup,
            {
                label: "Pharmacy & Inventory",
                items: [inventoryItem, dispensaryItem],
            },
            analyticsGroup,
        ];
    }, [isAdmin, isReceptionist, isInventoryManager, isDispensaryStaff]);

    const homeUrl = isDispensaryStaff
        ? dispensaryIndex.url()
        : isInventoryManager
          ? inventoryIndex.url()
          : isReceptionist
            ? "/opd"
            : "/dashboard";

    return (
        <Sidebar collapsible="offcanvas" {...props}>
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            className="data-[slot=sidebar-menu-button]:p-1.5! h-auto py-2"
                            render={<a href={homeUrl} />}
                        >
                            <BrandLogo size="sm" />
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent className="gap-4">
                {navGroups.map((group) => (
                    <NavMain
                        key={group.label}
                        label={group.label}
                        items={group.items}
                    />
                ))}
                {/* <NavDocuments items={data.documents} /> */}
                {/* <NavSecondary items={data.navSecondary} className="mt-auto" /> */}
            </SidebarContent>
            <SidebarFooter>
                <NavUser user={currentUser} />
            </SidebarFooter>
        </Sidebar>
    );
}
