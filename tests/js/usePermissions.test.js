// ══════════════════════════════════════════════════════════════════
//  usePermissions.test.js
//
//  Tests for resources/js/Composables/usePermissions.js — what the screen
//  uses to decide which buttons a user may see.
//
//  Protects: a Super Admin can do everything; everyone else only what
//  their user record lists; no user / no list means no permission.
//  (The server still checks every action — this only hides buttons.)
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { beforeEach, describe, expect, test, vi } from 'vitest'
import { setPageProps } from './_pageHelpers.js'
import { usePermissions } from '../../resources/js/Composables/usePermissions.js'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

beforeEach(() => setPageProps({}))

describe('can()', () => {
    test('a Super Admin may do anything, even what is not listed', () => {
        setPageProps({ auth: { user: { is_super_admin: true, permissions: [] } } })
        expect(usePermissions().can('delete farms')).toBe(true)
    })

    test('an ordinary user may do only what is listed', () => {
        setPageProps({ auth: { user: { is_super_admin: false, permissions: ['view farms', 'create farms'] } } })
        const { can } = usePermissions()
        expect(can('view farms')).toBe(true)
        expect(can('create farms')).toBe(true)
        expect(can('delete farms')).toBe(false)
    })

    test('a user with no permission list may do nothing', () => {
        setPageProps({ auth: { user: { is_super_admin: false } } })
        expect(usePermissions().can('view farms')).toBe(false)
    })

    test('nobody signed in may do nothing and nothing crashes', () => {
        const p = usePermissions()
        expect(p.can('view farms')).toBe(false)
        expect(p.isSuperAdmin.value).toBe(false)
        expect(p.permissions.value).toEqual([])
    })

    test('the helper follows the page data when it changes', () => {
        setPageProps({ auth: { user: { permissions: [] } } })
        const p = usePermissions()
        expect(p.can('view farms')).toBe(false)
        setPageProps({ auth: { user: { permissions: ['view farms'] } } })
        expect(p.can('view farms')).toBe(true)
    })
})
