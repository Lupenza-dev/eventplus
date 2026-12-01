import { Form, Head } from '@inertiajs/react';
import { Lock, Pencil, Plus, ShieldCheck, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { systemSettings } from '@/routes';
import { destroy, index as rolesIndex, store, update } from '@/routes/roles';

type Role = {
    id: number;
    name: string;
    permissions: string[];
    users_count: number;
    is_system: boolean;
};

type Props = {
    roles: Role[];
    permissions: string[];
};

function RoleFormFields({
    role,
    permissions,
    errors,
}: {
    role?: Role;
    permissions: string[];
    errors: Partial<Record<string, string>>;
}) {
    const [selected, setSelected] = useState<string[]>(role?.permissions ?? []);
    const prefix = role ? `role-${role.id}` : 'role-new';
    const allSelected =
        permissions.length > 0 && selected.length === permissions.length;

    function toggle(permission: string, checked: boolean) {
        setSelected((current) =>
            checked
                ? [...current, permission]
                : current.filter((name) => name !== permission),
        );
    }

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor={`${prefix}-name`}>Role name</Label>
                <Input
                    id={`${prefix}-name`}
                    name="name"
                    required={!role?.is_system}
                    disabled={role?.is_system}
                    autoFocus={!role?.is_system}
                    defaultValue={role?.name}
                    placeholder="e.g. Event Reviewer"
                />
                {role?.is_system && (
                    <p className="text-xs text-muted-foreground">
                        System roles keep their name because the app relies on
                        it.
                    </p>
                )}
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-3">
                <div className="flex items-center justify-between gap-2">
                    <Label>Permissions</Label>
                    {permissions.length > 0 && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                setSelected(allSelected ? [] : [...permissions])
                            }
                        >
                            {allSelected ? 'Clear all' : 'Select all'}
                        </Button>
                    )}
                </div>

                {selected.map((permission) => (
                    <input
                        key={permission}
                        type="hidden"
                        name="permissions[]"
                        value={permission}
                    />
                ))}

                {permissions.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No permissions defined yet. Run the permission seeder to
                        populate them.
                    </p>
                ) : (
                    <div className="grid max-h-72 gap-3 overflow-y-auto rounded-lg border p-3 sm:grid-cols-2">
                        {permissions.map((permission) => {
                            const id = `${prefix}-permission-${permission.replaceAll(' ', '-')}`;

                            return (
                                <div
                                    key={permission}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={id}
                                        checked={selected.includes(permission)}
                                        onCheckedChange={(checked) =>
                                            toggle(permission, checked === true)
                                        }
                                    />
                                    <Label
                                        htmlFor={id}
                                        className="cursor-pointer font-normal capitalize"
                                    >
                                        {permission}
                                    </Label>
                                </div>
                            );
                        })}
                    </div>
                )}
                <InputError message={errors.permissions} />
            </div>
        </>
    );
}

function CreateRoleDialog({ permissions }: { permissions: string[] }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    New role
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>New role</DialogTitle>
                    <DialogDescription>
                        Name the role and choose what its users can do.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...store.form()}
                    resetOnSuccess
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <RoleFormFields
                                permissions={permissions}
                                errors={errors}
                            />
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Create
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function EditRoleDialog({
    role,
    permissions,
}: {
    role: Role;
    permissions: string[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={`Edit ${role.name}`}
                >
                    <Pencil className="h-4 w-4" aria-hidden="true" />
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit role</DialogTitle>
                    <DialogDescription>
                        Changes apply to every user with the{' '}
                        <span className="font-semibold text-foreground">
                            {role.name}
                        </span>{' '}
                        role.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...update.form(role.id)}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <RoleFormFields
                                role={role}
                                permissions={permissions}
                                errors={errors}
                            />
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Save changes
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function DeleteRoleDialog({ role }: { role: Role }) {
    const [open, setOpen] = useState(false);
    const inUse = role.users_count > 0;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label={`Delete ${role.name}`}
                    className="text-destructive hover:text-destructive"
                >
                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete role</DialogTitle>
                    <DialogDescription>
                        {inUse ? (
                            <>
                                <span className="font-semibold text-foreground">
                                    {role.name}
                                </span>{' '}
                                is assigned to {role.users_count} user
                                {role.users_count === 1 ? '' : 's'}. Give them
                                another role before deleting it.
                            </>
                        ) : (
                            <>
                                Delete the{' '}
                                <span className="font-semibold text-foreground">
                                    {role.name}
                                </span>{' '}
                                role? This cannot be undone.
                            </>
                        )}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...destroy.form(role.id)}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing || inUse}
                            >
                                {processing && <Spinner />}
                                Delete
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function Roles({ roles, permissions }: Props) {
    return (
        <>
            <Head title="Roles" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">
                            Roles
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Create roles and choose which permissions each one
                            grants.
                        </p>
                    </div>
                    <CreateRoleDialog permissions={permissions} />
                </div>

                {roles.length === 0 ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <span className="flex h-12 w-12 items-center justify-center rounded-full bg-primary/10">
                            <ShieldCheck
                                className="h-6 w-6 text-primary"
                                aria-hidden="true"
                            />
                        </span>
                        <p className="font-medium">No roles yet</p>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            Create your first role and it will appear here.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full min-w-[560px] text-sm">
                            <thead>
                                <tr className="border-b bg-muted/50 text-left">
                                    <th className="px-4 py-3 font-medium">
                                        Role
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Permissions
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Users
                                    </th>
                                    <th className="w-24 px-4 py-3 text-right font-medium">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {roles.map((role) => (
                                    <tr
                                        key={role.id}
                                        className="border-b align-top transition-colors last:border-b-0 hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2 font-medium">
                                                {role.name}
                                                {role.is_system && (
                                                    <Badge
                                                        variant="outline"
                                                        className="gap-1 text-muted-foreground"
                                                    >
                                                        <Lock
                                                            className="h-3 w-3"
                                                            aria-hidden="true"
                                                        />
                                                        System
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            {role.permissions.length === 0 ? (
                                                <span className="text-muted-foreground">
                                                    None
                                                </span>
                                            ) : (
                                                <div className="flex max-w-xl flex-wrap gap-1">
                                                    {role.permissions.map(
                                                        (permission) => (
                                                            <Badge
                                                                key={permission}
                                                                variant="secondary"
                                                                className="capitalize"
                                                            >
                                                                {permission}
                                                            </Badge>
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            <span className="inline-flex items-center gap-1.5">
                                                <Users
                                                    className="h-4 w-4"
                                                    aria-hidden="true"
                                                />
                                                {role.users_count}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <EditRoleDialog
                                                    role={role}
                                                    permissions={permissions}
                                                />
                                                {!role.is_system && (
                                                    <DeleteRoleDialog
                                                        role={role}
                                                    />
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

Roles.layout = {
    breadcrumbs: [
        {
            title: 'System Settings',
            href: systemSettings(),
        },
        {
            title: 'Roles',
            href: rolesIndex(),
        },
    ],
};
