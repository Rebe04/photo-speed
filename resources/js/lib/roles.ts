/** Roles de App\Enums\Role, como se muestran en el admin (1.25). */
export type RoleName = 'athlete' | 'photographer' | 'organizer' | 'admin';

const roleLabels: Record<RoleName, string> = {
    athlete: 'Competidor',
    photographer: 'Fotógrafo',
    organizer: 'Organizador',
    admin: 'Admin',
};

export const roleOptions = Object.entries(roleLabels) as [RoleName, string][];

export function roleLabel(role: string): string {
    return roleLabels[role as RoleName] ?? role;
}
