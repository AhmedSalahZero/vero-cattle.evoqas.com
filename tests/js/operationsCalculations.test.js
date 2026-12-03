// ══════════════════════════════════════════════════════════════════
//  operationsCalculations.test.js
//
//  The farm-operations screens where the screen works out money or
//  quantities for the user before saving:
//
//    Feed / Rations         live nutrition totals              (#16)
//    Feed / Consumption     batch cost, stock location, WAC    (#17, #43)
//    Health / CreateEdit    medicine cost, stock light, +14 d  (#14)
//    Vaccinations           vaccine cost per animal            (#18)
//    Animals / CreateEdit   bulk price & freight split         (#12)
//    Sales / CreateEdit     batch price per kg, totals, due date (#20)
//
//  Every expected number was worked out by hand first; the working
//  is written beside the test.  The server (bcmath) stays the final
//  judge — these tests protect what the user SEES and what is SENT.
//
//  @layer    Test (frontend)
// ══════════════════════════════════════════════════════════════════

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'
import { inertiaMock, openPage, resetPageWorld, saved, setPageProps, state } from './_pageHelpers.js'
import { useLocale } from '../../resources/js/Composables/useLocale.js'
import Rations from '../../resources/js/Pages/Feed/Rations/Index.vue'
import Consumption from '../../resources/js/Pages/Feed/Consumption/Index.vue'
import HealthForm from '../../resources/js/Pages/Health/CreateEdit.vue'
import Vaccinations from '../../resources/js/Pages/Vaccinations/Index.vue'
import AnimalForm from '../../resources/js/Pages/Animals/CreateEdit.vue'
import SaleForm from '../../resources/js/Pages/Sales/CreateEdit.vue'

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock)

const Frame = { template: '<div><slot name="header" /><slot /></div>' }
const open = (component, props) =>
    openPage(component, props, { global: { stubs: { AuthenticatedLayout: Frame } } })
const tick = async () => { await nextTick(); await nextTick() }

beforeEach(async () => {
    resetPageWorld()
    setPageProps({ auth: { user: { name: 'T', is_super_admin: true, permissions: [] }, permissions: [] } })
    useLocale().setLocale('en')
    await nextTick()
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, json: async () => ({}) })))
})
afterEach(() => { vi.unstubAllGlobals() })

// ══════════════════════════════════════════════════════════════════
//  FEED RATIONS — live nutrition (#16)
//     cost  = Σ qty × unit cost
//     DM kg = Σ qty × DM %
//     CP %  = Σ (qty × CP %) ÷ Σ qty × 100
// ══════════════════════════════════════════════════════════════════
const feedItems = [
    { id: 1, name_en: 'Corn', unit_cost: 10, dm_pct: 88, cp_pct: 9 },
    { id: 2, name_en: 'Soy meal', unit_cost: 20, dm_pct: 90, cp_pct: 44 },
]
const rationPage = () => open(Rations, { rations: [], farms: [], lots: [], feedItems })
const setRationLines = (s, lines) => { s.form.lines = lines.map(([feed_item_id, qty_per_head_kg]) => ({ feed_item_id, qty_per_head_kg })) }

describe('Feed rations — live nutrition (#16)', () => {
    test('6 kg corn + 2 kg soy per head: cost 100, dry matter 7.08 kg, protein 17.75 %', () => {
        // cost 6×10 + 2×20 = 100 · DM 6×0.88 + 2×0.90 = 5.28 + 1.80 = 7.08
        // CP kg 6×0.09 + 2×0.44 = 0.54 + 0.88 = 1.42 · CP % = 1.42 ÷ 8 × 100 = 17.75
        const s = state(rationPage())
        s.openCreate()
        setRationLines(s, [[1, '6'], [2, '2']])
        expect(s.liveNutrition.cost).toBeCloseTo(100, 6)
        expect(s.liveNutrition.dmKg).toBeCloseTo(7.08, 6)
        expect(s.liveNutrition.cpPct).toBeCloseTo(17.75, 6)
    })

    test('a single ingredient gives that ingredient\'s own percentages', () => {
        const s = state(rationPage())
        s.openCreate()
        setRationLines(s, [[2, '5']])      // 5 kg soy: cost 100, DM 4.5, CP 44 %
        expect(s.liveNutrition.cost).toBeCloseTo(100, 6)
        expect(s.liveNutrition.dmKg).toBeCloseTo(4.5, 6)
        expect(s.liveNutrition.cpPct).toBeCloseTo(44, 6)
    })

    test('lines with no feed, zero/negative/blank quantity or an unknown feed are ignored', () => {
        const s = state(rationPage())
        s.openCreate()
        setRationLines(s, [['', '3'], [1, '0'], [1, '-2'], [1, ''], [99, '4'], [1, '2']])
        // only the last line counts: 2 kg corn → cost 20, DM 1.76, CP 9 %
        expect(s.liveNutrition.cost).toBeCloseTo(20, 6)
        expect(s.liveNutrition.dmKg).toBeCloseTo(1.76, 6)
        expect(s.liveNutrition.cpPct).toBeCloseTo(9, 6)
    })

    test('an empty ration shows zeros (no divide by zero)', () => {
        const s = state(rationPage())
        s.openCreate()
        expect(s.liveNutrition).toEqual({ cost: 0, dmKg: 0, cpPct: 0 })
    })

    test('numbers typed as text work the same as numbers', () => {
        const s = state(rationPage())
        s.openCreate()
        setRationLines(s, [['1', '2.5']])
        expect(s.liveNutrition.cost).toBeCloseTo(25, 6)
    })
})

describe('Feed rations — editing the ingredient list and saving', () => {
    test('add line appends an empty ingredient; remove never leaves the ration with none', () => {
        const s = state(rationPage())
        s.openCreate()
        s.addLine()
        expect(s.form.lines).toHaveLength(2)
        s.removeLine(1)
        s.removeLine(0)
        expect(s.form.lines).toHaveLength(1)
    })

    test('a new ration saves with POST, an existing one with PUT', () => {
        const s = state(rationPage())
        s.openCreate()
        s.submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/feed.rations.store' })
        s.openEdit({ id: 9, farm_id: 1, lot_id: 2, name: 'R', effective_date: '2026-01-01', is_active: true, lines: [{ feed_item_id: 1, qty_per_head_kg: 4 }] })
        s.submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/feed.rations.update/9' })
        expect(s.form.lines).toEqual([{ feed_item_id: 1, qty_per_head_kg: 4 }])
    })

    test('changing the farm clears the lot (lots belong to a farm)', async () => {
        const s = state(rationPage())
        s.openCreate()
        s.form.farm_id = 1
        await tick()
        s.form.lot_id = 5
        s.form.farm_id = 2
        await tick()
        expect(s.form.lot_id).toBe('')
    })
})

// ══════════════════════════════════════════════════════════════════
//  FEED CONSUMPTION — batch cost, location and WAC (#17, #43)
// ══════════════════════════════════════════════════════════════════
const feedStock = [
    {
        id: 31, name_en: 'Corn',
        location_stocks: [
            { location_id: 1, farm_id: null, qty_on_hand: 5000, unit_cost: 10.5, location_name_en: 'Central store' },
            { location_id: 2, farm_id: 7, qty_on_hand: 800, unit_cost: 11.25, location_name_en: 'Farm 7 barn' },
            { location_id: 3, farm_id: 8, qty_on_hand: 300, unit_cost: 12, location_name_en: 'Farm 8 barn' },
            { location_id: 4, farm_id: 7, qty_on_hand: 0, unit_cost: 9, location_name_en: 'Empty barn' },
        ],
    },
    { id: 32, name_en: 'Hay', location_stocks: [{ location_id: 5, farm_id: 7, qty_on_hand: 100, unit_cost: 4, location_name_en: 'Hay shed' }] },
]
const consumptionPage = (props = {}) => open(Consumption, {
    records: { data: [], links: [], last_page: 1 },
    farms: [{ id: 7, name_en: 'Farm 7' }, { id: 8, name_en: 'Farm 8' }],
    lots: [{ id: 70, farm_id: 7, name: 'Lot A' }, { id: 71, farm_id: 8, name: 'Lot B' }],
    inventoryFeedItems: feedStock,
    lotsAnimals: { 70: [{ id: 1, tag: 'A1' }, { id: 2, tag: 'A2' }, { id: 3, tag: 'A3' }], 71: [{ id: 9, tag: 'B1' }] },
    ...props,
})
const setRows = (s, rows) => { s.batchForm.rows = rows.map(([qty_kg, unit_cost]) => ({ inventory_item_id: '', location_id: '', qty_kg, unit_cost })) }

describe('Feed consumption — live batch total (#17, rounded per row like the server)', () => {
    test('100 kg × 10.50 + 50 kg × 4.00 = 1,250.00', () => {
        // 100×10.5 = 1,050.00 · 50×4 = 200.00
        const s = state(consumptionPage())
        s.openBatch()
        setRows(s, [[100, 10.5], [50, 4]])
        expect(s.batchTotalCost).toBe(1250)
    })

    test('each row is rounded to the piaster HALF UP before adding: 1.005 → 1.01, two such rows = 2.02', () => {
        const s = state(consumptionPage())
        s.openBatch()
        setRows(s, [[1, 1.005]])
        expect(s.batchTotalCost).toBe(1.01)
        setRows(s, [[1, 1.005], [1, 1.005]])
        expect(s.batchTotalCost).toBe(2.02)        // rounding the sum once would give 2.01
    })

    test('1,234.5 kg at a cost of 3.333: 1,234.5 × 3.333 = 4,114.5885 → 4,114.59', () => {
        const s = state(consumptionPage())
        s.openBatch()
        setRows(s, [[1234.5, 3.333]])
        expect(s.batchTotalCost).toBe(4114.59)
    })

    test('blank quantity or cost counts as zero; no rows with values gives 0', () => {
        const s = state(consumptionPage())
        s.openBatch()
        setRows(s, [['', 5], [10, '']])
        expect(s.batchTotalCost).toBe(0)
    })
})

describe('Feed consumption — which stock the user can pick, and the cost that follows', () => {
    test('only locations with stock are offered: this farm\'s and the central store, never another farm\'s', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        s.batchForm.rows[0].inventory_item_id = 31
        expect(s.itemLocations(0).map((l) => l.location_id)).toEqual([1, 2])   // not 3 (farm 8), not 4 (empty)
    })

    test('an item with several locations makes the user choose; the cost is filled when chosen (stock average cost)', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        s.batchForm.rows[0].inventory_item_id = 31
        s.onInventoryItemChange(0)
        expect(s.batchForm.rows[0].location_id).toBe('')
        expect(s.batchForm.rows[0].unit_cost).toBe('')
        s.batchForm.rows[0].location_id = 2
        s.onLocationChange(0)
        expect(s.batchForm.rows[0].unit_cost).toBe(11.25)
    })

    test('an item with only one location with stock selects it and fills its cost at once', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        s.batchForm.rows[0].inventory_item_id = 32
        s.onInventoryItemChange(0)
        expect(s.batchForm.rows[0].location_id).toBe(5)
        expect(s.batchForm.rows[0].unit_cost).toBe(4)
    })

    test('an unknown item offers nothing', () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.rows[0].inventory_item_id = 999
        expect(s.itemLocations(0)).toEqual([])
        s.batchForm.rows[0].inventory_item_id = ''
        expect(s.itemLocations(0)).toEqual([])
    })

    test('rows: add, remove, and never fewer than one', () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.addBatchRow()
        expect(s.batchForm.rows).toHaveLength(2)
        s.removeBatchRow(0)
        s.removeBatchRow(0)
        expect(s.batchForm.rows).toHaveLength(1)
    })
})

describe('Feed consumption — farm, lot and animal selection (#43)', () => {
    test('choosing a farm shows only its lots and clears the lot', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        expect(s.batchLots.map((l) => l.id)).toEqual([70])
        s.batchForm.lot_id = 70
        s.batchForm.farm_id = 8
        await tick()
        expect(s.batchForm.lot_id).toBe('')
        expect(s.batchLots.map((l) => l.id)).toEqual([71])
    })

    test('choosing a lot loads that lot\'s animals from the page data and clears any earlier selection', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        s.batchForm.lot_id = 70
        await tick()
        expect(s.lotAnimals.map((a) => a.tag)).toEqual(['A1', 'A2', 'A3'])
        expect(s.batchForm.animal_ids).toEqual([])
    })

    test('toggle, select all and clear all', async () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.farm_id = 7
        await tick()
        s.batchForm.lot_id = 70
        await tick()
        s.toggleAnimal(2)
        s.toggleAnimal(3)
        expect(s.batchForm.animal_ids).toEqual([2, 3])
        s.toggleAnimal(2)
        expect(s.batchForm.animal_ids).toEqual([3])
        s.selectAllAnimals()
        expect(s.batchForm.animal_ids).toEqual([1, 2, 3])
        s.clearAllAnimals()
        expect(s.batchForm.animal_ids).toEqual([])
    })

    test('a lot with no animal data gives an empty list (no crash)', () => {
        const s = state(consumptionPage())
        s.loadLotAnimals(12345)
        expect(s.lotAnimals).toEqual([])
        s.loadLotAnimals('')
        expect(s.lotAnimals).toEqual([])
    })

    test('opening the batch window starts clean: today\'s date, one empty row, no animals', () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.batchForm.animal_ids = [1]
        s.batchForm.rows = []
        s.openBatch()
        expect(s.batchPanelOpen).toBe(true)
        expect(s.batchForm.rows).toHaveLength(1)
        expect(s.batchForm.animal_ids).toEqual([])
        expect(s.batchForm.date).toMatch(/^\d{4}-\d{2}-\d{2}$/)
    })

    test('Save sends the batch to feed.consumption.batch', () => {
        const s = state(consumptionPage())
        s.openBatch()
        s.submitBatch()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/feed.consumption.batch' })
    })

    test('editing a record copies its values; Save uses PUT to that record', () => {
        const s = state(consumptionPage())
        s.openEdit({ id: 4, farm_id: 7, lot_id: 70, inventory_item_id: 31, location_id: 2, date: '2026-05-05', qty_kg: 120, unit_cost: 11.25, total_cost: 1350, notes: null, animal_ids: [1, 2] })
        expect(s.editForm).toMatchObject({ qty_kg: 120, unit_cost: 11.25, total_cost: 1350, notes: '', animal_ids: [1, 2] })
        s.submitEdit()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/feed.consumption.update/4' })
    })
})

describe('Feed consumption — number display', () => {
    test('variance: positive is over (+), negative is under, zero is exact; blank is a dash', () => {
        const s = state(consumptionPage())
        expect(s.varianceClass(5)).toBe('var-over')
        expect(s.varianceClass(-5)).toBe('var-under')
        expect(s.varianceClass(0)).toBe('var-exact')
        expect(s.varianceClass(null)).toBe('')
        expect(s.varianceSign(12.34)).toBe('+12.3')
        expect(s.varianceSign(-12.34)).toBe('-12.3')
        expect(s.varianceSign(null)).toBe('—')
        expect(s.fmtNum(1234.5)).toBe('1,234.50')
        expect(s.fmtNum('')).toBe('—')
    })
})

// ══════════════════════════════════════════════════════════════════
//  HEALTH RECORD — medicine cost, stock light, withdrawal date (#14)
// ══════════════════════════════════════════════════════════════════
const medicines = [
    {
        id: 5, name_en: 'Oxytet', unit: 'ml', unit_cost: 12.5, qty_on_hand: 10, farm_id: 1,
        location_stocks: [{ location_id: 20, qty_on_hand: 10, unit_cost: 12.5, location_name_en: 'Store' }],
    },
    {
        id: 6, name_en: 'Ivermec', unit: 'ml', unit_cost: 7.333, qty_on_hand: 100, farm_id: 1,
        location_stocks: [
            { location_id: 21, qty_on_hand: 60, unit_cost: 7.333, location_name_en: 'A' },
            { location_id: 22, qty_on_hand: 40, unit_cost: 7.4, location_name_en: 'B' },
            { location_id: 23, qty_on_hand: 0, unit_cost: 7.4, location_name_en: 'C' },
        ],
    },
]
const healthPage = (props = {}) => open(HealthForm, { mode: 'create', farms: [{ id: 1 }], lots: [], animals: [], medicines, vets: [], ...props })
const pickMedicine = async (s, id) => { s.form.inventory_item_id = id; await tick() }

describe('Health record — cost preview: unit cost × dose, to the piaster', () => {
    test('2.5 ml of a 12.50 medicine costs 31.25', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        s.form.dose = 2.5
        await tick()
        expect(s.form.cost).toBe('31.25')
    })

    test('3 ml at 7.333 = 21.999 → 22.00', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 6)
        s.form.dose = 3
        await tick()
        expect(s.form.cost).toBe('22.00')
    })

    test('changing the dose changes the cost again', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        s.form.dose = 2
        await tick()
        expect(s.form.cost).toBe('25.00')
        s.form.dose = 4
        await tick()
        expect(s.form.cost).toBe('50.00')
    })

    test('no dose, a zero dose or no medicine gives no cost', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        s.form.dose = 0
        await tick()
        expect(s.form.cost).toBe('')
        await pickMedicine(s, '')
        s.form.dose = 3
        await tick()
        expect(s.form.cost).toBe('')
    })

    test('the dose unit follows the medicine and is cleared when no medicine is chosen', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        expect(s.form.dose_unit).toBe('ml')
        await pickMedicine(s, '')
        expect(s.form.dose_unit).toBe('')
    })
})

describe('Health record — stock light', () => {
    test.each([
        // stock 10 ml
        [1, 'ok'],        // 10 ≥ 3×1
        [3, 'ok'],        // 10 ≥ 9
        [4, 'low'],       // 10 < 12
        [10, 'low'],      // exactly all of it
        [11, 'insufficient'],
    ])('stock 10 ml, dose %s → %s', async (dose, expected) => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        s.form.dose = dose
        expect(s.stockStatus).toBe(expected)
    })

    test('no stock at all is "empty"; no medicine gives no light', async () => {
        const s = state(healthPage({ medicines: [{ ...medicines[0], qty_on_hand: 0 }] }))
        expect(s.stockStatus).toBe(null)
        await pickMedicine(s, 5)
        s.form.dose = 1
        expect(s.stockStatus).toBe('empty')
    })
})

describe('Health record — locations of the chosen medicine', () => {
    test('only locations that have stock are offered; a single one is selected automatically', async () => {
        const s = state(healthPage())
        await pickMedicine(s, 5)
        await tick()
        expect(s.form.location_id).toBe(20)
        await pickMedicine(s, 6)
        await tick()
        expect(s.medicineLocations.map((l) => l.location_id)).toEqual([21, 22])
        expect(s.form.location_id).toBe('')            // two to choose from: user decides
    })
})

describe('Health record — withdrawal date suggestion (treatment date + 14 days)', () => {
    test.each([
        ['2026-03-20', '2026-04-03'],
        ['2026-12-25', '2027-01-08'],   // crosses the year
        ['2026-02-20', '2026-03-06'],   // 28-day February
        ['2028-02-20', '2028-03-05'],   // leap year
        ['2026-01-01', '2026-01-15'],
    ])('treatment on %s → clear on %s', async (date, expected) => {
        const s = state(healthPage())
        s.form.type = 'treatment'
        s.form.date = date
        await tick()
        expect(s.form.withdrawal_clear_date).toBe(expected)
    })

    test('the suggestion follows the date until the user types a date of their own', async () => {
        const s = state(healthPage())
        s.form.type = 'treatment'
        s.form.date = '2026-03-20'
        await tick()
        s.onWithdrawalInput()
        s.form.withdrawal_clear_date = '2026-05-01'
        s.form.date = '2026-03-25'
        await tick()
        expect(s.form.withdrawal_clear_date).toBe('2026-05-01')
    })

    test('a type other than treatment has no withdrawal date', async () => {
        const s = state(healthPage())
        s.form.type = 'treatment'
        s.form.date = '2026-03-20'
        await tick()
        s.form.type = 'checkup'
        await tick()
        expect(s.form.withdrawal_clear_date).toBe('')
    })

    test('editing an existing record never overwrites its saved date', async () => {
        const s = state(healthPage({
            mode: 'edit',
            record: { id: 3, type: 'treatment', date: '2026-03-20', withdrawal_clear_date: '2026-04-15', inventory_item_id: null },
        }))
        s.form.date = '2026-03-22'
        await tick()
        expect(s.form.withdrawal_clear_date).toBe('2026-04-15')
    })
})

describe('Health record — cascades and saving', () => {
    test('choosing a farm clears lot and animal; choosing a lot lists only its animals', async () => {
        const animals = [{ id: 1, lot_id: 10, farm_id: 1 }, { id: 2, lot_id: 11, farm_id: 1 }, { id: 3, lot_id: 10, farm_id: 1 }]
        const s = state(healthPage({ lots: [{ id: 10, farm_id: 1 }, { id: 11, farm_id: 1 }], animals }))
        s.form.farm_id = 1
        await tick()
        s.form.lot_id = 10
        await tick()
        expect(s.filteredAnimals.map((a) => a.id)).toEqual([1, 3])
        s.form.animal_id = 1
        s.form.farm_id = 2
        await tick()
        expect([s.form.lot_id, s.form.animal_id]).toEqual(['', ''])
    })

    test('a new record is saved with POST, an edited one with PUT', () => {
        const s = state(healthPage())
        s.submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/health.store' })
        const e = state(healthPage({ mode: 'edit', record: { id: 8, type: 'treatment', date: '2026-03-20' } }))
        e.submit()
        expect(saved[1]).toMatchObject({ method: 'put', url: '/health.update/8' })
    })
})

// ══════════════════════════════════════════════════════════════════
//  VACCINATIONS — cost per animal (#18)
// ══════════════════════════════════════════════════════════════════
const vaccines = [
    {
        id: 41, name_en: 'FMD', unit: 'ml',
        location_stocks: [{ location_id: 1, qty_on_hand: 50, unit_cost: 12.34, location_name_en: 'Fridge' }],
    },
    {
        id: 42, name_en: 'Brucella', unit: 'ml',
        location_stocks: [
            { location_id: 2, qty_on_hand: 20, unit_cost: 3.333, location_name_en: 'Fridge 1' },
            { location_id: 3, qty_on_hand: 20, unit_cost: 4, location_name_en: 'Fridge 2' },
            { location_id: 4, qty_on_hand: 0, unit_cost: 9, location_name_en: 'Empty' },
        ],
    },
]
const vaccinePage = () => open(Vaccinations, {
    records: { data: [], links: [], meta: {} }, inventoryVaccines: vaccines, farms: [], lots: [], filters: {},
})
const vForm = (extra = {}) => ({ inventory_item_id: '', location_id: '', dose_given_ml: '', cost: '', ...extra })

describe('Vaccinations — cost preview per animal (#18)', () => {
    test('a vaccine with one stocked location fills location and cost at once: 2.5 ml × 12.34 = 30.85', () => {
        const s = state(vaccinePage())
        const f = vForm({ inventory_item_id: 41, dose_given_ml: '2.5' })
        s.onVaccineItemChange(f)
        expect(f.location_id).toBe(1)
        expect(f.cost).toBe('30.85')
    })

    test('with several stocked locations the user picks; picking gives the cost: 3 ml × 3.333 = 9.999 → 10.00', () => {
        const s = state(vaccinePage())
        const f = vForm({ inventory_item_id: 42, dose_given_ml: '3' })
        s.onVaccineItemChange(f)
        expect(f.location_id).toBe('')
        expect(f.cost).toBe('')
        f.location_id = 2
        s.onVaccineLocationChange(f)
        expect(f.cost).toBe('10.00')
        f.location_id = 3
        s.onVaccineLocationChange(f)
        expect(f.cost).toBe('12.00')        // 3 × 4.00
    })

    test('an empty location is never offered', () => {
        const s = state(vaccinePage())
        expect(s.vaccineLocations(42).map((l) => l.location_id)).toEqual([2, 3])
    })

    test('changing the dose recalculates the cost; no dose gives no cost', () => {
        const s = state(vaccinePage())
        const f = vForm({ inventory_item_id: 41, dose_given_ml: '2' })
        s.onVaccineItemChange(f)
        expect(f.cost).toBe('24.68')
        f.dose_given_ml = '4'
        s.refreshCost(f)
        expect(f.cost).toBe('49.36')
        f.dose_given_ml = ''
        s.refreshCost(f)
        expect(f.cost).toBe('')
        f.dose_given_ml = '0'
        s.refreshCost(f)
        expect(f.cost).toBe('')
    })
})

// ══════════════════════════════════════════════════════════════════
//  ANIMALS — bulk purchase price & freight split (#12)
// ══════════════════════════════════════════════════════════════════
const farmsForAnimals = [{ id: 1, company_id: 3 }]
// sum of money amounts in whole piasters (avoids decimal noise in the check itself)
const cents = (list) => list.reduce((a, v) => a + Math.round(parseFloat(v) * 100), 0)
const animalPage = (props = {}) => open(AnimalForm, { farms: farmsForAnimals, lots: [], suppliers: [], breeds: [], ...props })

describe('Animals bulk — Mode A: same average for every animal', () => {
    test('90,000 for 30 head = 3,000.00 each; freight 600 for 30 = 20.00 each', () => {
        const s = state(animalPage())
        s.bulk.count = 30
        s.bulk.total_price = 90000
        s.bulk.total_freight = 600
        expect(s.avgPricePerAnimal).toBe('3000.00')
        expect(s.freightPerAnimal).toBe('20.00')
    })

    test('1,000 for 3 head = 333.33 each (to the piaster)', () => {
        const s = state(animalPage())
        s.bulk.count = 3
        s.bulk.total_price = 1000
        expect(s.avgPricePerAnimal).toBe('333.33')
    })

    test('no count, no price or zero gives nothing (no divide by zero)', () => {
        const s = state(animalPage())
        expect(s.avgPricePerAnimal).toBe(null)
        s.bulk.total_price = 1000
        expect(s.avgPricePerAnimal).toBe(null)
        s.bulk.count = 0
        expect(s.avgPricePerAnimal).toBe(null)
        s.bulk.count = 4
        s.bulk.total_price = 0
        expect(s.avgPricePerAnimal).toBe(null)
        expect(s.freightPerAnimal).toBe(null)
    })

    test('tag "to" number = from + count − 1: from 101, 5 head → 105; nothing typed → dash', () => {
        const s = state(animalPage())
        expect(s.tagTo).toBe('—')
        s.bulk.tag_from = 101
        s.bulk.count = 5
        s.bulk.rfid_from = 9000
        expect([s.tagTo, s.rfidTo]).toEqual([105, 9004])
    })
})

describe('Animals bulk — automatic tag prefix', () => {
    test('it is built from company, farm name, year and month: TAG/CO3/NOR/2026/06/', async () => {
        const s = state(animalPage({ farms: [{ id: 1, company_id: 3, name_en: 'North Farm' }] }))
        s.bulk.farm_id = 1
        s.bulk.purchase_date = '2026-06-15'
        await tick()
        expect(s.bulk.tag_prefix).toBe('TAG/CO3/NOR/2026/06/')
    })

    test('a farm with only an Arabic name or symbols falls back to FM; spaces and symbols are dropped', async () => {
        const s = state(animalPage({ farms: [{ id: 1, company_id: 3, name_ar: 'مزرعة' }, { id: 2, company_id: 3, name_en: 'a-b c' }] }))
        s.bulk.farm_id = 1
        s.bulk.purchase_date = '2026-06-15'
        await tick()
        expect(s.bulk.tag_prefix).toBe('TAG/CO3/FM/2026/06/')
        s.bulk.farm_id = 2
        await tick()
        expect(s.bulk.tag_prefix).toBe('TAG/CO3/ABC/2026/06/')
    })

    test('when receiving a purchase order, the PO reference decides: PO/ACM/NRT/2026/05/0007 → TAG/ACM/NRT/2026/05/', () => {
        const po = { id: 9, po_reference: 'PO/ACM/NRT/2026/05/0007', company_id: 3, farm_id: 1, date: '2026-05-10', supplier: {}, farm: {}, min_head: 1, max_head: 2, received_head: 0 }
        const s = state(animalPage({ mode: 'purchase', po }))
        expect(s.bulk.tag_prefix).toBe('TAG/ACM/NRT/2026/05/')
    })

    test('editing an existing animal does not generate a prefix', () => {
        const s = state(animalPage({ animal: { id: 3, tag: 'X1', farm_id: 1 } }))
        expect(s.bulk.tag_prefix).toBe('')
    })
})

describe('Animals bulk — Mode B: the table of animals', () => {
    test('the table has one row per head with consecutive tags and RFIDs', async () => {
        const s = state(animalPage())
        s.bulk.tag_prefix = 'T-'
        s.bulk.tag_from = 98
        s.bulk.rfid_prefix = 'R'
        s.bulk.rfid_from = 5
        s.bulk.count = 4
        await tick()
        expect(s.tableRows.map((r) => r.tag)).toEqual(['T-98', 'T-99', 'T-100', 'T-101'])
        expect(s.tableRows.map((r) => r.rfid)).toEqual(['R5', 'R6', 'R7', 'R8'])
    })

    test('with no starting number the rows are numbered from 1', async () => {
        const s = state(animalPage())
        s.bulk.tag_prefix = ''
        s.bulk.count = 3
        await tick()
        expect(s.tableRows.map((r) => r.tag)).toEqual(['1', '2', '3'])
    })

    test('changing the count keeps the weights already typed; zero or above 5,000 empties the table', async () => {
        const s = state(animalPage())
        s.bulk.count = 3
        await tick()
        s.tableRows[0].weight = '310'
        s.tableRows[1].weight = '320'
        s.bulk.count = 4
        await tick()
        expect(s.tableRows.map((r) => r.weight)).toEqual(['310', '320', '', ''])
        s.bulk.count = 5001
        await tick()
        expect(s.tableRows).toEqual([])
        s.bulk.count = 0
        await tick()
        expect(s.tableRows).toEqual([])
    })

    test('copy down repeats a weight to every row below; a blank weight copies nothing', async () => {
        const s = state(animalPage())
        s.bulk.count = 4
        await tick()
        s.tableRows[1].weight = '300'
        s.copyDown(1)
        expect(s.tableRows.map((r) => r.weight)).toEqual(['', '300', '300', '300'])
        s.tableRows[0].weight = ''
        s.copyDown(0)
        expect(s.tableRows.map((r) => r.weight)).toEqual(['', '300', '300', '300'])
    })
})

describe('Animals bulk — Mode B: price shared by weight  price_i = total × w_i ÷ Σw', () => {
    const weighed = async (weights, total, freight = '') => {
        const s = state(animalPage())
        s.bulk.count = weights.length
        s.bulk.total_price = total
        s.bulk.total_freight = freight
        await tick()
        weights.forEach((w, i) => { s.tableRows[i].weight = w })
        return s
    }

    test('weights 300 / 400 / 300 for 10,000: 3,000.00 / 4,000.00 / 3,000.00', async () => {
        const s = await weighed([300, 400, 300], 10000)
        expect(s.sumWeights).toBe(1000)
        expect(s.tableRows.map((r) => s.rowPricePerHead(r))).toEqual(['3000.00', '4000.00', '3000.00'])
    })

    test('weights 200 / 300 / 500 for 1,000: 200.00 / 300.00 / 500.00', async () => {
        const s = await weighed([200, 300, 500], 1000)
        expect(s.tableRows.map((r) => s.rowPricePerHead(r))).toEqual(['200.00', '300.00', '500.00'])
    })

    test('freight is shared the same way: 500 over 300 / 700 = 150.00 / 350.00', async () => {
        const s = await weighed([300, 700], 0, 500)
        expect(s.tableRows.map((r) => s.rowFreightPerHead(r))).toEqual(['150.00', '350.00'])
    })

    test('no weights yet, or no total typed: every price is 0.00', async () => {
        const s = await weighed(['', ''], 10000)
        expect(s.tableRows.map((r) => s.rowPricePerHead(r))).toEqual(['0.00', '0.00'])
        const t = await weighed([300, 400], '')
        expect(t.tableRows.map((r) => t.rowPricePerHead(r))).toEqual(['0.00', '0.00'])
    })

    test('1,000 over three equal animals: 333.33 + 333.33 + 333.34 — the last animal takes the leftover piaster', async () => {
        const s = await weighed([100, 100, 100], 1000)
        const prices = s.tableRows.map((r) => s.rowPricePerHead(r))
        expect(prices).toEqual(['333.33', '333.33', '333.34'])
        expect(cents(prices)).toBe(100000)
    })

    test('the leftover goes to the last animal that HAS a weight, never to an empty row', async () => {
        // 1,000 over weights 100 / 100 / 100 / (blank): the blank row stays 0.00
        const s = await weighed([100, 100, 100, ''], 1000)
        const prices = s.tableRows.map((r) => s.rowPricePerHead(r))
        expect(prices).toEqual(['333.33', '333.33', '333.34', '0.00'])
    })

    test('uneven weights always add up to the typed total, to the piaster (7 animals, 12,345.67)', async () => {
        const s = await weighed([312, 287.5, 401, 350.25, 299, 330, 415.75], 12345.67)
        expect(cents(s.tableRows.map((r) => s.rowPricePerHead(r)))).toBe(1234567)
    })

    test('freight is shared with the same rule: 100 over three equal animals = 33.33 + 33.33 + 33.34', async () => {
        const s = await weighed([100, 100, 100], 0, 100)
        expect(s.tableRows.map((r) => s.rowFreightPerHead(r))).toEqual(['33.33', '33.33', '33.34'])
    })
})

describe('Animals bulk — Mode A: the shares add up to the typed total', () => {
    const modeA = async (count, price, freight = '') => {
        const s = state(animalPage())
        Object.assign(s.bulk, { farm_id: 1, company_id: 3, sex: 'male', breed: 'H', purchase_date: '2026-06-15', source: 'purchased' })
        await tick()
        Object.assign(s.bulk, { count, total_price: price, total_freight: freight, avg_weight: 300 })
        s.submit()
        return inertiaMock.router.post.mock.calls.at(-1)[1].animals
    }

    test('1,000 over 3 head sends 333.33, 333.33, 333.34', async () => {
        const animals = await modeA(3, 1000)
        expect(animals.map((a) => a.purchase_price)).toEqual([333.33, 333.33, 333.34])
    })

    test('10,000 over 7 head sends six at 1,428.57 and the last at 1,428.58 — total exactly 10,000.00', async () => {
        const animals = await modeA(7, 10000)
        expect(animals.map((a) => a.purchase_price)).toEqual([1428.57, 1428.57, 1428.57, 1428.57, 1428.57, 1428.57, 1428.58])
        expect(cents(animals.map((a) => a.purchase_price))).toBe(1000000)
    })

    test('when the shares round UP the last animal gets a cent less: 2.00 over 3 = 0.67 + 0.67 + 0.66', async () => {
        const animals = await modeA(3, 2)
        expect(animals.map((a) => a.purchase_price)).toEqual([0.67, 0.67, 0.66])
    })

    test('freight is shared the same way; no freight typed sends nothing', async () => {
        const animals = await modeA(3, 1000, 100)
        expect(animals.map((a) => a.freight_cost)).toEqual([33.33, 33.33, 33.34])
        const none = await modeA(2, 1000, '')
        expect(none.map((a) => a.freight_cost)).toEqual([null, null])
    })

    test('an exact split is unchanged: 90,000 over 30 head is 3,000.00 each', async () => {
        const animals = await modeA(30, 90000)
        expect(new Set(animals.map((a) => a.purchase_price))).toEqual(new Set([3000]))
    })
})

describe('Animals bulk — saving', () => {
    const readyBulk = async (extra = {}) => {
        const s = state(animalPage(extra))
        Object.assign(s.bulk, { farm_id: 1, company_id: 3, sex: 'male', breed: 'Holstein', purchase_date: '2026-06-15', source: 'purchased' })
        await tick()          // the page builds its own tag prefix when farm / date change; let it finish
        return s
    }

    test('Mode A sends every animal with the same weight and the price share', async () => {
        const s = await readyBulk()
        Object.assign(s.bulk, { count: 3, total_price: 1000, total_freight: 90, avg_weight: 350, tag_prefix: 'H-', tag_from: 7, rfid_from: 70 })
        s.submit()
        const [url, payload] = inertiaMock.router.post.mock.calls[0]
        expect(url).toBe('/animals.storeBulk')
        expect(payload.company_id).toBe(3)
        expect(payload.animals).toHaveLength(3)
        expect(payload.animals.map((a) => a.tag)).toEqual(['H-7', 'H-8', 'H-9'])
        expect(payload.animals[0]).toMatchObject({ weight_kg: 350, purchase_price: 333.33, freight_cost: 30, sex: 'male', breed: 'Holstein', farm_id: 1 })
        expect(payload.animals[2].purchase_price).toBe(333.34)
    })

    test('Mode B sends each animal\'s own weight and weight-shared price; a blank weight is sent as nothing', async () => {
        const s = await readyBulk()
        s.entryMode = 'B'
        Object.assign(s.bulk, { count: 3, total_price: 1000 })
        await tick()
        s.tableRows[0].weight = '200'
        s.tableRows[1].weight = '300'
        s.tableRows[2].weight = '500'
        s.submit()
        const animals = inertiaMock.router.post.mock.calls[0][1].animals
        expect(animals.map((a) => a.weight_kg)).toEqual([200, 300, 500])
        expect(animals.map((a) => a.purchase_price)).toEqual([200, 300, 500])
        s.tableRows[1].weight = ''
        s.submit()
        expect(inertiaMock.router.post.mock.calls[1][1].animals[1].weight_kg).toBe(null)
    })

    test('no animal count: nothing is sent and the user is told', async () => {
        const s = await readyBulk()
        s.submit()
        expect(inertiaMock.router.post).not.toHaveBeenCalled()
        expect(s.bulkErrors.count).toBe('Enter a valid animal count')
        expect(s.isSubmitting).toBe(false)
    })

    test('the same message appears in Arabic when the language is Arabic', async () => {
        const s = await readyBulk()
        useLocale().setLocale('ar')
        await nextTick()
        s.submit()
        expect(s.bulkErrors.count).toBe('أدخل عدداً صحيحاً من الماشيةات')
    })

    test('receiving a purchase order sends to the receipt route with the receipt details', async () => {
        const po = { id: 55, company_id: 3, farm_id: 1, lot_id: null, supplier_id: 2, date: '2026-06-01', estimated_avg_weight_kg: 340, supplier: {}, farm: {}, min_head: 10, max_head: 20, received_head: 0 }
        const s = state(animalPage({ mode: 'purchase', po }))
        expect(s.isPurchaseMode).toBe(true)
        expect(s.bulk.source).toBe('purchased')
        Object.assign(s.bulk, { count: 2, total_price: 800, total_freight: 40, sex: 'male', breed: 'X', notes: 'lorry 4' })
        await tick()
        s.submit()
        const [url, payload] = inertiaMock.router.post.mock.calls[0]
        expect(url).toBe('/procurement.confirm-receipt/55')
        expect(payload).toMatchObject({ batch_date: '2026-06-01', receipt_mode: 'bulk_avg', freight_allocated: 40, batch_notes: 'lorry 4' })
        expect(payload.animals).toHaveLength(2)
        expect(payload.animals[0].weight_kg).toBe(340)
        expect(payload.company_id).toBeUndefined()
    })

    test('receiving a purchase order in per-animal mode says "bulk_range"; no freight sends 0', async () => {
        const po = { id: 56, company_id: 3, farm_id: 1, supplier_id: 2, date: '2026-06-01', supplier: {}, farm: {}, min_head: 1, max_head: 5, received_head: 0 }
        const s = state(animalPage({ mode: 'purchase', po }))
        s.entryMode = 'B'
        s.bulk.count = 1
        await tick()
        s.submit()
        expect(inertiaMock.router.post.mock.calls[0][1]).toMatchObject({ receipt_mode: 'bulk_range', freight_allocated: 0 })
    })

    test('a single animal (Mode C) is saved with POST as a form; an existing one with PUT', () => {
        const s = state(animalPage())
        s.entryMode = 'C'
        s.submit()
        expect(saved[0]).toMatchObject({ method: 'post', url: '/animals.store' })
        expect(saved[0].options.forceFormData).toBe(true)
        const e = state(animalPage({ animal: { id: 12, tag: 'A12', farm_id: 1 } }))
        expect(e.entryMode).toBe('C')
        e.submit()
        expect(saved[1]).toMatchObject({ method: 'post', url: '/animals.update/12' })
        expect(saved[1].data._method).toBe('PUT')
    })
})

// ══════════════════════════════════════════════════════════════════
//  SALES — batch price, totals, due date (#20)
//     P_kg = T ÷ Σ w_i     P_head_i = P_kg × w_i
// ══════════════════════════════════════════════════════════════════
const saleAnimals = (weights) => weights.map((w, i) => ({
    id: i + 1, tag: `A${i + 1}`, weight_kg: w, has_weight: w != null, slaughter_id: null,
}))
const salePage = (props = {}) => open(SaleForm, { mode: 'create', farms: [{ id: 1 }], customers: [{ id: 1 }], ...props })
const withAnimals = (weights, pick = null) => {
    const s = state(salePage())
    s.farmAnimals = saleAnimals(weights)
    s.selectedIds = pick ?? s.farmAnimals.map((a) => a.id)
    return s
}

describe('Sales batch — price per kg from a typed total', () => {
    test('120,000 over 400 + 350 + 250 kg: 120.00 per kg → 48,000 / 42,000 / 30,000', () => {
        // Σw = 1,000 kg · P_kg = 120,000 ÷ 1,000 = 120
        const s = withAnimals([400, 350, 250])
        s.batchTotalAmount = '120000'
        expect(s.selectedTotalWeight).toBe(1000)
        expect(s.batchDerivedPricePerKg).toBe(120)
        expect(s.selectedAnimals.map((a) => s.batchHeadPrice(a))).toEqual([48000, 42000, 30000])
        expect(s.batchTotal).toBe(120000)
    })

    test('an animal with no weight is left out of the batch even when ticked', () => {
        const s = withAnimals([400, null, 600])
        s.batchTotalAmount = '100000'
        expect(s.selectedAnimals.map((a) => a.id)).toEqual([1, 3])
        expect(s.batchDerivedPricePerKg).toBe(100)
    })

    test('no total, or no animals ticked: price per kg is 0', () => {
        const s = withAnimals([400, 350])
        expect(s.batchDerivedPricePerKg).toBe(0)
        s.batchTotalAmount = '5000'
        s.selectedIds = []
        expect(s.batchDerivedPricePerKg).toBe(0)
    })

    test('1,000 over three 100-kg animals: head prices 333.33 + 333.33 + 333.34 — the lines add up to exactly 1,000.00', () => {
        const s = withAnimals([100, 100, 100])
        s.batchTotalAmount = '1000'
        const lines = s.buildLinesFromBatch()
        expect(lines.map((l) => l.price_per_head)).toEqual([333.33, 333.33, 333.34])
        expect(Math.round(lines.reduce((a, l) => a + l.price_per_head, 0) * 100) / 100).toBe(1000)
        expect(lines[0].price_per_kg).toBe(3.3333)       // 4 decimals
    })

    test('each line carries the animal, its weight and the "per head" price mode', () => {
        const s = withAnimals([400, 350, 250])
        s.batchTotalAmount = '120000'
        expect(s.buildLinesFromBatch()[1]).toMatchObject({ animal_id: 2, pricing_mode: 'per_head', price_per_head: 42000, qty_kg: 350 })
    })
})

describe('Sales batch — price per kg typed directly', () => {
    test('118.75 per kg: 400 kg → 47,500.00, 350 kg → 41,562.50, 250 kg → 29,687.50; total 118,750.00', () => {
        // 400×118.75 = 47,500 · 350×118.75 = 41,562.5 · 250×118.75 = 29,687.5
        const s = withAnimals([400, 350, 250])
        s.batchPricingMode = 'per_kg'
        s.batchPricePerKg = '118.75'
        expect(s.batchDerivedPricePerKg).toBe(118.75)
        expect(s.batchTotal).toBe(118750)
        expect(s.buildLinesFromBatch().map((l) => l.price_per_head)).toEqual([47500, 41562.5, 29687.5])
    })

    test('each head price is rounded before adding: 3 animals of 100.1 kg at 1.005 per kg', () => {
        // 100.1 × 1.005 = 100.6005 → 100.60 each → total 301.80 (not 301.80 from 301.8015 by luck: lines decide)
        const s = withAnimals([100.1, 100.1, 100.1])
        s.batchPricingMode = 'per_kg'
        s.batchPricePerKg = '1.005'
        expect(s.batchTotal).toBe(301.8)
    })
})

describe('Sales — totals, discount, individual lines', () => {
    test('discount 500 off 120,000 = 119,500; a discount bigger than the sale never gives a negative total', () => {
        const s = withAnimals([400, 350, 250])
        s.batchTotalAmount = '120000'
        s.form.discount = '500'
        expect(s.subtotal).toBe(120000)
        expect(s.totalAmount).toBe(119500)
        s.form.discount = '999999'
        expect(s.totalAmount).toBe(0)
        s.form.discount = ''
        expect(s.totalAmount).toBe(120000)
    })

    test('a line priced per kg: 95.5 × 410.5 kg = 39,202.75', () => {
        const s = state(salePage())
        expect(s.lineTotal({ pricing_mode: 'per_kg', price_per_kg: '95.5', qty_kg: '410.5' })).toBe(39202.75)
    })

    test('a line priced per head is its own price; empty or invalid lines are 0', () => {
        const s = state(salePage())
        expect(s.lineTotal({ pricing_mode: 'per_head', price_per_head: '15000' })).toBe(15000)
        expect(s.lineTotal({ pricing_mode: 'per_head', price_per_head: '' })).toBe(0)
        expect(s.lineTotal({ pricing_mode: 'per_kg', price_per_kg: '95', qty_kg: '' })).toBe(0)
        expect(s.lineTotal({ pricing_mode: 'per_kg', price_per_kg: '-5', qty_kg: '10' })).toBe(0)
    })

    test('rounding is half-up to the piaster, like the server: 1.005 × 1 kg = 1.01', () => {
        const s = state(salePage())
        expect(s.lineTotal({ pricing_mode: 'per_kg', price_per_kg: '1.005', qty_kg: '1' })).toBe(1.01)
    })

    test('the individual subtotal adds the rounded lines: 15,000 + 39,202.75 = 54,202.75', () => {
        const s = state(salePage())
        s.entryMode = 'individual'
        s.form.lines = [
            { pricing_mode: 'per_head', price_per_head: '15000', price_per_kg: '', qty_kg: '' },
            { pricing_mode: 'per_kg', price_per_kg: '95.5', qty_kg: '410.5', price_per_head: '' },
        ]
        expect(s.individualSubtotal).toBe(54202.75)
        expect(s.subtotal).toBe(54202.75)
    })

    test('add and remove lines; the last line cannot be removed', () => {
        const s = state(salePage())
        s.addLine()
        expect(s.form.lines).toHaveLength(2)
        s.removeLine(0)
        s.removeLine(0)
        expect(s.form.lines).toHaveLength(1)
    })

    test('choosing an animal on a line fills its weight, but never overwrites a weight already typed', () => {
        const s = state(salePage())
        s.farmAnimals = saleAnimals([420])
        const line = { animal_id: 1, slaughter_id: '', qty_kg: '' }
        s.onAnimalSelected(line)
        expect(line.qty_kg).toBe(420)
        const typed = { animal_id: 1, slaughter_id: '', qty_kg: '400' }
        s.onAnimalSelected(typed)
        expect(typed.qty_kg).toBe('400')
    })
})

describe('Sales — saving', () => {
    test('a batch sale posts the lines with subtotal and total as two-decimal text', () => {
        const s = withAnimals([400, 350, 250])
        s.batchTotalAmount = '120000'
        s.form.discount = '500'
        s.form.farm_id = ''             // (animals are already in the page)
        s.submit()
        expect(saved).toHaveLength(1)
        expect(saved[0]).toMatchObject({ method: 'post', url: '/sales.store' })
        expect(saved[0].data.subtotal).toBe('120000.00')
        expect(saved[0].data.total_amount).toBe('119500.00')
        expect(saved[0].data.lines).toHaveLength(3)
    })

    test('nothing ticked: nothing is sent and the user is asked to select an animal', () => {
        const s = withAnimals([400], [])
        s.batchTotalAmount = '1000'
        s.submit()
        expect(saved).toHaveLength(0)
        expect(s.submitError).toBe('Please select at least one animal')
    })

    test('animals ticked but no price or total: nothing is sent and the user is asked for a price', () => {
        const s = withAnimals([400, 350])
        s.submit()
        expect(saved).toHaveLength(0)
        expect(s.submitError).toBe('Please enter a price or total amount')
    })

    test('the same messages appear in Arabic', async () => {
        const s = withAnimals([400], [])
        useLocale().setLocale('ar')
        await nextTick()
        s.submit()
        expect(s.submitError).toBe('يرجى اختيار ماشية واحد على الأقل')
    })

    test('editing a sale opens in line-by-line mode and saves with PUT', () => {
        const s = state(salePage({
            mode: 'edit',
            sale: { id: 31, farm_id: 1, customer_id: 1, date: '2026-06-01', discount: '0', lines: [{ animal_id: 1, price_per_head: 5000, qty_kg: 400 }] },
        }))
        expect(s.entryMode).toBe('individual')
        s.submit()
        expect(saved[0]).toMatchObject({ method: 'put', url: '/sales.update/31' })
        expect(saved[0].data.total_amount).toBe('5000.00')
    })
})

describe('Sales — due date = sale date + payment terms (local calendar)', () => {
    test.each([
        ['2026-01-31', 30, '2026-03-02'],
        ['2026-12-20', 30, '2027-01-19'],
        ['2028-02-15', 14, '2028-02-29'],
        ['2026-06-10', 0, '2026-06-10'],
        ['2026-06-10', '45', '2026-07-25'],
    ])('%s + %s days → %s', (date, days, expected) => {
        expect(state(salePage()).dueDateFrom(date, days)).toBe(expected)
    })

    test('no date or no terms gives no due date', () => {
        const s = state(salePage())
        expect(s.dueDateFrom('', 30)).toBe('')
        expect(s.dueDateFrom('2026-06-10', '')).toBe('')
    })

    test('the due date follows the sale date and the terms while the user edits them', async () => {
        const s = state(salePage())
        s.form.date = '2026-06-10'
        s.form.payment_terms_days = 20
        await tick()
        expect(s.form.due_date).toBe('2026-06-30')
        s.form.payment_terms_days = 60
        await tick()
        expect(s.form.due_date).toBe('2026-08-09')
    })

    test('an existing sale keeps its saved due date when opened', () => {
        const s = state(salePage({
            mode: 'edit',
            sale: { id: 2, farm_id: 1, customer_id: 1, date: '2026-06-10', payment_terms_days: 30, due_date: '2026-09-01', lines: [{ animal_id: 1, price_per_head: 100 }] },
        }))
        expect(s.form.due_date).toBe('2026-09-01')
    })
})
