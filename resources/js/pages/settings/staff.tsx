import * as React from "react";
import { Link } from "@inertiajs/react";
import axios from "axios";
import {
    ArrowLeftIcon,
    CheckCircle2Icon,
    Edit3Icon,
    LockIcon,
    PlusIcon,
    ShieldCheckIcon,
    UsersIcon,
    XCircleIcon,
} from "lucide-react";
import { toast } from "sonner";

import Layout from "../layout/Layout";
import api from "@/lib/api";
import { store, update } from "@/actions/App/Http/Controllers/StaffUserController";
import { index as inventoryIndex } from "@/actions/App/Http/Controllers/InventoryController";
import type { StaffUser } from "@/types/inventory";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";

interface Props {
    staffUsers: StaffUser[];
}

function getErrorMessage(error: unknown, fallback: string): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as
            | { message?: string; errors?: Record<string, string[]> }
            | undefined;
        if (data?.errors) {
            const first = Object.values(data.errors).flat()[0];
            if (first) return first;
        }
        if (data?.message) return data.message;
    }
    return fallback;
}

function roleLabel(role: string): string {
    if (role === "inventory_manager") return "Inventory Manager (Supervisor)";
    if (role === "inventory_staff") return "Inventory Staff";
    if (role === "admin") return "Administrator";
    return role;
}

export default function StaffSettingsPage({ staffUsers: initialUsers }: Props) {
    const [users, setUsers] = React.useState<StaffUser[]>(initialUsers);
    const [isCreateOpen, setIsCreateOpen] = React.useState(false);
    const [editingUser, setEditingUser] = React.useState<StaffUser | null>(null);
    const [isSubmitting, setIsSubmitting] = React.useState(false);

    // Create form
    const [name, setName] = React.useState("");
    const [email, setEmail] = React.useState("");
    const [password, setPassword] = React.useState("");
    const [role, setRole] = React.useState<"inventory_manager" | "inventory_staff">(
        "inventory_staff",
    );

    // Edit form
    const [editName, setEditName] = React.useState("");
    const [editRole, setEditRole] = React.useState<"inventory_manager" | "inventory_staff">(
        "inventory_staff",
    );
    const [editActive, setEditActive] = React.useState<boolean>(true);
    const [editPassword, setEditPassword] = React.useState("");

    const openEdit = (user: StaffUser) => {
        setEditingUser(user);
        setEditName(user.name);
        setEditRole(
            user.role === "inventory_manager"
                ? "inventory_manager"
                : "inventory_staff",
        );
        setEditActive(Boolean(user.is_active));
        setEditPassword("");
    };

    const handleCreate = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        try {
            const res = await api.post<{ staffUser: StaffUser; message: string }>(
                store.url(),
                { name, email, password, role },
            );
            setUsers((prev) => [...prev, res.data.staffUser]);
            toast.success(res.data.message || "Staff account created.");
            setIsCreateOpen(false);
            setName("");
            setEmail("");
            setPassword("");
            setRole("inventory_staff");
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to create staff account."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleUpdate = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingUser) return;
        setIsSubmitting(true);
        try {
            const payload: Record<string, unknown> = {
                name: editName,
                role: editRole,
                is_active: editActive,
            };
            if (editPassword.trim() !== "") {
                payload.password = editPassword;
            }
            const res = await api.patch<{ staffUser: StaffUser; message: string }>(
                update.url({ id: editingUser.id }),
                payload,
            );
            setUsers((prev) =>
                prev.map((u) => (u.id === editingUser.id ? res.data.staffUser : u)),
            );
            toast.success(res.data.message || "Staff account updated.");
            setEditingUser(null);
        } catch (err) {
            toast.error(getErrorMessage(err, "Failed to update staff account."));
        } finally {
            setIsSubmitting(false);
        }
    };

    const toggleActiveQuick = async (target: StaffUser) => {
        try {
            const res = await api.patch<{ staffUser: StaffUser; message: string }>(
                update.url({ id: target.id }),
                { is_active: !target.is_active },
            );
            setUsers((prev) =>
                prev.map((u) => (u.id === target.id ? res.data.staffUser : u)),
            );
            toast.success(
                res.data.staffUser.is_active
                    ? `${target.name} activated.`
                    : `${target.name} deactivated.`,
            );
        } catch (err) {
            toast.error(getErrorMessage(err, "Could not update active status."));
        }
    };

    const managerCount = users.filter(
        (u) => u.role === "inventory_manager" && u.is_active,
    ).length;
    const staffCount = users.filter(
        (u) => u.role === "inventory_staff" && u.is_active,
    ).length;

    return (
        <Layout>
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-8 max-w-6xl mx-auto w-full">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b pb-5">
                    <div>
                        <div className="flex items-center gap-2 mb-1">
                            <Button
                                variant="ghost"
                                size="sm"
                                render={
                                    <Link
                                        href="/dashboard"
                                        className="text-muted-foreground hover:text-foreground -ml-2 px-2 text-xs"
                                    />
                                }
                            >
                                <ArrowLeftIcon className="size-3.5 mr-1" />
                                Back to Dashboard
                            </Button>
                        </div>
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-foreground flex items-center gap-2.5">
                            <UsersIcon className="size-6 text-primary" />
                            Inventory &amp; Dispensary Staff Accounts
                        </h1>
                        <p className="text-xs sm:text-sm text-muted-foreground mt-1">
                            Provision inventory managers (supervisors) and dispensary staff counters with scoped inventory-only access.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            render={
                                <Link
                                    href={inventoryIndex.url()}
                                    className="text-xs inline-flex items-center gap-1.5"
                                />
                            }
                        >
                            Open Inventory Workspace
                        </Button>
                        <Button
                            onClick={() => setIsCreateOpen(true)}
                            className="bg-primary text-primary-foreground font-medium text-xs sm:text-sm cursor-pointer"
                        >
                            <PlusIcon className="size-4 mr-1" />
                            Add Staff Account
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-4">
                        <div>
                            <CardTitle className="text-base font-semibold">
                                Configured Accounts &amp; Roles
                            </CardTitle>
                            <CardDescription className="text-xs mt-0.5">
                                Inventory roles are isolated from clinical dashboards, patient charts, and admin reports.
                            </CardDescription>
                        </div>
                        <div className="flex items-center gap-2">
                            <Badge variant="outline" className="text-xs">
                                {managerCount} Managers
                            </Badge>
                            <Badge variant="outline" className="text-xs">
                                {staffCount} Counter Staff
                            </Badge>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow className="text-xs bg-muted/40">
                                        <TableHead>Staff Name</TableHead>
                                        <TableHead>Login Email</TableHead>
                                        <TableHead>Assigned Role</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Actions</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.map((u) => {
                                        const isEditable =
                                            u.role === "inventory_manager" ||
                                            u.role === "inventory_staff";

                                        return (
                                            <TableRow key={u.id} className="text-xs">
                                                <TableCell className="font-semibold text-foreground">
                                                    {u.name}
                                                </TableCell>
                                                <TableCell className="font-mono text-[11px] text-muted-foreground">
                                                    {u.email}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            u.role === "inventory_manager"
                                                                ? "bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300"
                                                                : u.role === "inventory_staff"
                                                                  ? "bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300"
                                                                  : "bg-slate-100 text-slate-700 border-slate-200"
                                                        }
                                                    >
                                                        {u.role === "inventory_manager" && (
                                                            <ShieldCheckIcon className="size-3 mr-1" />
                                                        )}
                                                        {roleLabel(u.role)}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {u.is_active ? (
                                                        <Badge className="bg-emerald-600 text-white text-[10px] gap-1">
                                                            <CheckCircle2Icon className="size-3" />
                                                            Active
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="secondary"
                                                            className="text-[10px] gap-1 text-muted-foreground"
                                                        >
                                                            <XCircleIcon className="size-3" />
                                                            Deactivated
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {isEditable ? (
                                                        <div className="flex items-center justify-end gap-1.5">
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="h-7 text-xs cursor-pointer"
                                                                onClick={() => openEdit(u)}
                                                            >
                                                                <Edit3Icon className="size-3 mr-1" />
                                                                Edit / Reset
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 text-xs cursor-pointer"
                                                                onClick={() =>
                                                                    toggleActiveQuick(u)
                                                                }
                                                            >
                                                                {u.is_active
                                                                    ? "Deactivate"
                                                                    : "Activate"}
                                                            </Button>
                                                        </div>
                                                    ) : (
                                                        <span className="text-[11px] text-muted-foreground inline-flex items-center gap-1">
                                                            <LockIcon className="size-3" />
                                                            System Admin
                                                        </span>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>

                {/* Create Dialog */}
                <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Create Inventory / Dispensary Account</DialogTitle>
                            <DialogDescription>
                                Assign supervisor (Inventory Manager) or dispensary counter (Inventory Staff) permissions.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleCreate} className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="staff-name">Full Name</Label>
                                <Input
                                    id="staff-name"
                                    value={name}
                                    onChange={(e) => setName(e.target.value)}
                                    placeholder="e.g. Anita Menon"
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staff-email">Login Email</Label>
                                <Input
                                    id="staff-email"
                                    type="email"
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                    placeholder="anita@medipro.com"
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staff-role">Role</Label>
                                <Select
                                    value={role}
                                    onValueChange={(v) =>
                                        setRole(
                                            v === "inventory_manager"
                                                ? "inventory_manager"
                                                : "inventory_staff",
                                        )
                                    }
                                >
                                    <SelectTrigger id="staff-role" className="w-full h-9">
                                        <SelectValue>
                                            {role === "inventory_manager"
                                                ? "Inventory Manager (Supervisor)"
                                                : "Inventory Staff (Dispense Counter)"}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="inventory_staff">
                                            Inventory Staff (Dispense Counter)
                                        </SelectItem>
                                        <SelectItem value="inventory_manager">
                                            Inventory Manager (Supervisor)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="staff-password">Initial Password</Label>
                                <Input
                                    id="staff-password"
                                    type="password"
                                    minLength={6}
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    placeholder="Minimum 6 characters"
                                    required
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsCreateOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={isSubmitting}>
                                    {isSubmitting ? "Creating..." : "Create Account"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Edit / Password Reset Dialog */}
                <Dialog
                    open={Boolean(editingUser)}
                    onOpenChange={(open) => !open && setEditingUser(null)}
                >
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Edit Staff Account</DialogTitle>
                            <DialogDescription>
                                Update {editingUser?.email}&apos;s role, access status, or password.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleUpdate} className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="edit-staff-name">Full Name</Label>
                                <Input
                                    id="edit-staff-name"
                                    value={editName}
                                    onChange={(e) => setEditName(e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="edit-staff-role">Role</Label>
                                <Select
                                    value={editRole}
                                    onValueChange={(v) =>
                                        setEditRole(
                                            v === "inventory_manager"
                                                ? "inventory_manager"
                                                : "inventory_staff",
                                        )
                                    }
                                >
                                    <SelectTrigger id="edit-staff-role" className="w-full h-9">
                                        <SelectValue>
                                            {editRole === "inventory_manager"
                                                ? "Inventory Manager (Supervisor)"
                                                : "Inventory Staff (Dispense Counter)"}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="inventory_staff">
                                            Inventory Staff (Dispense Counter)
                                        </SelectItem>
                                        <SelectItem value="inventory_manager">
                                            Inventory Manager (Supervisor)
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="edit-staff-status">Account Status</Label>
                                <Select
                                    value={editActive ? "active" : "inactive"}
                                    onValueChange={(v) => setEditActive(v === "active")}
                                >
                                    <SelectTrigger id="edit-staff-status" className="w-full h-9">
                                        <SelectValue>
                                            {editActive ? "Active" : "Deactivated"}
                                        </SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="active">Active</SelectItem>
                                        <SelectItem value="inactive">Deactivated</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="edit-staff-password">
                                    New Password (optional)
                                </Label>
                                <Input
                                    id="edit-staff-password"
                                    type="password"
                                    minLength={6}
                                    value={editPassword}
                                    onChange={(e) => setEditPassword(e.target.value)}
                                    placeholder="Leave blank to keep existing password"
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditingUser(null)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={isSubmitting}>
                                    {isSubmitting ? "Saving..." : "Save Changes"}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </Layout>
    );
}
