<script setup>
import { computed, onMounted, ref } from 'vue'

const page = ref('dashboard')
const vehicles = ref([])
const dashboard = ref({ stats: {}, reminders: [], recentServices: [], recentFuel: [], recentExpenses: [] })
const services = ref([])
const fuelEntries = ref([])
const expenses = ref([])
const reminders = ref([])
const documents = ref([])
const documentUploading = ref(false)
const documentFile = ref(null)
const documentVehicleId = ref('')
const documentTargetType = ref('vehicle')
const documentTargetId = ref('')
const documentLabel = ref('')
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const notice = ref('')
const selectedVehicle = ref('all')
const modal = ref('')
const form = ref({})
const search = ref('')
const budgetStatus = ref({ connected: false })
const budgetAccounts = ref([])
const budgetCategories = ref([])
const budgetTransactions = ref([])
const budgetTransactionsLoading = ref(false)
const budgetTransactionsOffset = ref(0)
const budgetTransactionsHasMore = ref(false)
const budgetImportVisible = ref(false)
const budgetImportSearch = ref('')
const budgetImportFrom = ref('')
const budgetImportTo = ref('')
const selectedBudgetAccountIds = ref([])
const budgetPassword = ref('')
const budgetLoginName = ref('')
const budgetError = ref('')
const budgetAccountId = ref('')
const budgetCategoryId = ref('')
const budgetLoading = ref(false)
const photoVehicle = ref(null)
const photoCandidates = ref([])
const photoLoading = ref(false)

const nav = [
  { id: 'dashboard', label: 'Tableau de bord', icon: '▦' },
  { id: 'vehicles', label: 'Mes véhicules', icon: '🚘' },
  { id: 'maintenance', label: 'Entretiens', icon: '🔧' },
  { id: 'fuel', label: 'Carburant', icon: '⛽' },
  { id: 'expenses', label: 'Dépenses', icon: '€' },
  { id: 'reminders', label: 'Échéances', icon: '◷' },
  { id: 'statistics', label: 'Statistiques', icon: '▥' },
  { id: 'documents', label: 'Documents', icon: '▤' },
  { id: 'settings', label: 'Intégrations', icon: '⚙' },
]
const currentVehicle = computed(() => vehicles.value.find(v => String(v.id) === String(selectedVehicle.value)) || (selectedVehicle.value === 'all' ? vehicles.value[0] : null) || null)
const money = cents => new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format((Number(cents) || 0) / 100)
const dateLabel = value => value ? new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' }).format(new Date(value + 'T12:00:00')) : '—'
const filtered = list => list.filter(x => selectedVehicle.value === 'all' || String(x.vehicle_id) === String(selectedVehicle.value))
const visibleVehicles = computed(() => vehicles.value.filter(v => [v.name,v.brand,v.model,v.registration].some(x => String(x || '').toLowerCase().includes(search.value.toLowerCase()))))
const yearFuel = computed(() => dashboard.value.stats?.annualFuelCents || 0)
const yearCosts = computed(() => (dashboard.value.stats?.annualExpensesCents || 0) + yearFuel.value + (dashboard.value.stats?.annualServiceCents || 0))
const averageConsumption = computed(() => {
  const rows = filtered(fuelEntries.value).map(x => ({ ...x, odo: Number(x.odometer_km), liters: Number(x.liters_milli) / 1000, full: Boolean(Number(x.full_tank)) })).filter(x => x.odo > 0).sort((a,b) => a.odo - b.odo)
  let previousFull = null
  let litersSinceFull = 0
  let totalLiters = 0
  let totalKm = 0
  for (const row of rows) {
    if (previousFull === null) {
      if (row.full) previousFull = row
      continue
    }
    litersSinceFull += row.liters
    if (row.full) {
      const distance = row.odo - previousFull.odo
      if (distance > 0) {
        totalLiters += litersSinceFull
        totalKm += distance
      }
      previousFull = row
      litersSinceFull = 0
    }
  }
  return totalKm > 0 ? totalLiters / totalKm * 100 : null
})
const vehicleAnalytics = computed(() => {
  const rows = selectedVehicle.value === 'all' ? vehicles.value : vehicles.value.filter(v => String(v.id) === String(selectedVehicle.value))
  return rows.map(vehicle => {
    const fuel = fuelEntries.value.filter(x => Number(x.vehicle_id) === Number(vehicle.id))
    const service = services.value.filter(x => Number(x.vehicle_id) === Number(vehicle.id))
    const other = expenses.value.filter(x => Number(x.vehicle_id) === Number(vehicle.id))
    const fuelTotal = fuel.reduce((a,x)=>a+Number(x.total_cents||0),0)
    const serviceTotal = service.reduce((a,x)=>a+Number(x.total_cents||0),0)
    const otherTotal = other.reduce((a,x)=>a+Number(x.amount_cents||0),0)
    const odometers = [...fuel.map(x=>Number(x.odometer_km||0)),...service.map(x=>Number(x.odometer_km||0))].filter(x=>x>0)
    const firstKm = odometers.length ? Math.min(...odometers) : null
    const currentKm = Math.max(Number(vehicle.current_odometer_km||0), ...(odometers.length ? odometers : [0]))
    const distance = firstKm !== null && currentKm > firstKm ? currentKm-firstKm : 0
    const total = fuelTotal + serviceTotal + otherTotal
    return { ...vehicle, total, fuelTotal, serviceTotal, otherTotal, distance, costPerKm:distance>0?total/100/distance:null }
  })
})
const annualTrend = computed(() => {
  const totals = new Map()
  const add = (date, amount) => { if (!date) return; const year=String(date).slice(0,4); totals.set(year,(totals.get(year)||0)+Number(amount||0)) }
  filtered(fuelEntries.value).forEach(x=>add(x.fill_date,x.total_cents))
  filtered(services.value).forEach(x=>add(x.service_date,x.total_cents))
  filtered(expenses.value).forEach(x=>add(x.expense_date,x.amount_cents))
  const max = Math.max(1,...totals.values())
  return [...totals.entries()].sort((a,b)=>a[0].localeCompare(b[0])).map(([year,amount])=>({year,amount,amountLabel:money(amount),percent:Math.max(3,amount/max*100)}))
})
const serviceFollowUps = computed(() => {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  return filtered(services.value)
    .filter(row => row.next_due_date || row.next_due_km !== null && row.next_due_km !== '')
    .map(row => {
      const vehicle = vehicles.value.find(v => Number(v.id) === Number(row.vehicle_id))
      const currentKm = Number(vehicle?.current_odometer_km || 0)
      const dueKm = row.next_due_km !== null && row.next_due_km !== '' ? Number(row.next_due_km) : null
      const remainingKm = dueKm !== null && currentKm > 0 ? dueKm - currentKm : null
      const dueDate = row.next_due_date ? new Date(row.next_due_date + 'T12:00:00') : null
      const remainingDays = dueDate ? Math.ceil((dueDate - today) / 86400000) : null
      const overdue = remainingKm !== null && remainingKm <= 0 || remainingDays !== null && remainingDays < 0
      const soon = !overdue && (remainingKm !== null && remainingKm <= 1000 || remainingDays !== null && remainingDays <= 30)
      const detail = [
        dueDate ? 'date : ' + dateLabel(row.next_due_date) : '',
        dueKm !== null ? 'kilométrage : ' + dueKm.toLocaleString('fr-FR') + ' km' : '',
      ].filter(Boolean).join(' · ')
      return { ...row, followUpTone: overdue ? 'late' : soon ? 'soon' : 'open', followUpLabel: overdue ? 'En retard' : soon ? 'Bientôt' : 'À venir', followUpDetail: detail }
    })
    .sort((a, b) => ({ late: 0, soon: 1, open: 2 }[a.followUpTone] - { late: 0, soon: 1, open: 2 }[b.followUpTone]) || String(a.next_due_date || '9999').localeCompare(String(b.next_due_date || '9999')))
})
const reminderState = row => {
  if (row.status === 'done') return {label:'Terminé',tone:'done'}
  const vehicle=vehicles.value.find(v=>Number(v.id)===Number(row.vehicle_id))
  const odo=Number(vehicle?.current_odometer_km||0)
  if (row.due_odometer_km && odo>0) {
    const remaining=Number(row.due_odometer_km)-odo
    if (remaining<=0) return {label:'En retard',tone:'late'}
    if (remaining<=1000) return {label:'Bientôt · '+remaining.toLocaleString('fr-FR')+' km',tone:'soon'}
  }
  if (row.due_date) {
    const days=Math.ceil((new Date(row.due_date+'T12:00:00')-new Date(new Date().toDateString()))/86400000)
    if (days<0) return {label:'En retard',tone:'late'}
    if (days<=30) return {label:'Bientôt · '+days+' j',tone:'soon'}
  }
  return {label:'À venir',tone:'open'}
}
const expenseBreakdown = computed(() => {
  const fuel = filtered(fuelEntries.value).reduce((a,x)=>a+Number(x.total_cents||0),0)
  const service = filtered(services.value).reduce((a,x)=>a+Number(x.total_cents||0),0)
  const other = filtered(expenses.value).reduce((a,x)=>a+Number(x.amount_cents||0),0)
  const total = fuel + service + other
  return [
    { label:'Carburant', amount:fuel, color:'fuel' },
    { label:'Entretiens', amount:service, color:'service' },
    { label:'Autres dépenses', amount:other, color:'other' },
  ].map(x=>({...x, percent:total ? x.amount/total*100 : 0})).filter(x=>x.amount>0)
})
const linkedBudgetIds = computed(() => new Set(fuelEntries.value.map(x => Number(x.budget_transaction_id)).filter(Boolean)))
const eligibleBudgetAccounts = computed(() => budgetAccounts.value.filter(a => !a.closed && !a.shared && a.currency === 'EUR'))
const unlinkedBudgetTransactions = computed(() => budgetTransactions.value.filter(t => {
  const accountId = String(t.account_id ?? t.accountId ?? '')
  const date = String(t.date || '').slice(0, 10)
  const tags = Array.isArray(t.tags) ? t.tags.map(tag => typeof tag === 'string' ? tag : (tag.name || '')).filter(Boolean) : []
  const searchText = [t.description, t.vendor, t.account_name, ...tags].join(' ').toLocaleLowerCase('fr-FR')
  return (!t.account_currency || t.account_currency === 'EUR')
    && selectedBudgetAccountIds.value.includes(accountId)
    && (!budgetImportFrom.value || date >= budgetImportFrom.value)
    && (!budgetImportTo.value || date <= budgetImportTo.value)
    && (!budgetImportSearch.value.trim() || searchText.includes(budgetImportSearch.value.trim().toLocaleLowerCase('fr-FR')))
    && !linkedBudgetIds.value.has(Number(t.id))
}))
const vehicleName = id => vehicles.value.find(v => String(v.id) === String(id))?.name || 'Véhicule'
const recordSearch = ref('')
const searched = (rows, fields) => filtered(rows).filter(row => !recordSearch.value.trim() || fields.some(field => String(row[field] ?? '').toLocaleLowerCase('fr-FR').includes(recordSearch.value.trim().toLocaleLowerCase('fr-FR'))))

function apiUrl(path) {
  return OC.generateUrl('/ocs/v2.php/apps/garage/api/v1/' + path + (path.includes('?') ? '&' : '?') + 'format=json')
}
async function api(path, options = {}) {
  const response = await fetch(apiUrl(path), {
    ...options,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'OCS-APIRequest': 'true', ...options.headers },
  })
  const raw = await response.text()
  let json = null
  if (raw.trim()) {
    try { json = JSON.parse(raw) } catch { throw new Error('Réponse serveur illisible.') }
  }
  if (!response.ok) throw new Error(json?.ocs?.data?.message || json?.message || 'Erreur HTTP ' + response.status)
  if (json?.ocs?.meta?.status === 'failure') throw new Error(json.ocs.meta.message || 'Erreur API')
  return json?.ocs?.data ?? json?.data ?? json
}
async function refresh() {
  loading.value = true
  error.value = ''
  try {
    const [data, s, f, e, r, d] = await Promise.all([
      api('dashboard'), api('services'), api('fuel'), api('expenses'), api('reminders'), api('documents'),
    ])
    dashboard.value = data
    vehicles.value = data.vehicles || []
    services.value = s || []
    fuelEntries.value = f || []
    expenses.value = e || []
    reminders.value = r || []
    documents.value = d || []
    if (!documentVehicleId.value && vehicles.value.length) documentVehicleId.value = String(vehicles.value[0].id)
  } catch (e) {
    error.value = e.message || 'Impossible de charger Garage.'
  } finally { loading.value = false }
}
async function loadBudget() {
  try {
    budgetStatus.value = await api('budget/status')
    budgetLoginName.value = budgetStatus.value.loginName || budgetStatus.value.uid || budgetLoginName.value
    if (budgetStatus.value.connected) {
      const [accounts, categories] = await Promise.all([api('budget/accounts'), api('budget/categories')])
      budgetAccounts.value = accounts || []
      budgetCategories.value = categories || []
      if (!budgetAccountId.value) budgetAccountId.value = String(budgetAccounts.value.find(a => !a.closed && !a.shared && a.currency === 'EUR')?.id || '')
      if (!selectedBudgetAccountIds.value.length) selectedBudgetAccountIds.value = eligibleBudgetAccounts.value.map(a => String(a.id))
      if (!budgetCategoryId.value) budgetCategoryId.value = String(budgetCategories.value.find(c => /carburant|essence|fuel/i.test(c.name))?.id || '')
    }
  } catch (e) { budgetStatus.value = { connected: false, error: e.message } }
}
async function openBudgetImport() {
  budgetImportVisible.value = true
  if (!budgetTransactions.value.length) await loadBudgetTransactions()
}
async function loadBudgetTransactions(reset = true) {
  if (!budgetStatus.value.connected || budgetTransactionsLoading.value) return
  if (reset) { budgetTransactionsOffset.value = 0; budgetTransactions.value = [] }
  budgetTransactionsLoading.value = true
  try {
    const result = await api('budget/transactions?limit=200&offset=' + budgetTransactionsOffset.value)
    const rows = Array.isArray(result) ? result : (result.transactions || [])
    budgetTransactions.value = reset ? rows : [...budgetTransactions.value, ...rows]
    budgetTransactionsOffset.value += rows.length
    budgetTransactionsHasMore.value = rows.length === 200
  } catch (e) { error.value = 'Impossible de lire les transactions Budget : ' + e.message }
  finally { budgetTransactionsLoading.value = false }
}
async function connectBudget() {
  budgetLoading.value = true
  budgetError.value = ''
  try {
    await api('budget/connect', { method: 'POST', body: JSON.stringify({ appPassword: budgetPassword.value, loginName: budgetLoginName.value.trim() }) })
    budgetPassword.value = ''
    await loadBudget()
    notice.value = 'Budget est connecté.'
  } catch (e) {
    budgetError.value = e.message || 'Connexion à Budget impossible.'
  } finally { budgetLoading.value = false }
}
async function disconnectBudget() {
  if (!window.confirm('Déconnecter Budget de Garage ?')) return
  await api('budget/connect', { method: 'DELETE' })
  budgetStatus.value = { connected: false }
  budgetAccounts.value = []
  budgetCategories.value = []
  notice.value = 'Budget a été déconnecté.'
}
async function openPhotoSearch(vehicle) {
  photoVehicle.value = vehicle
  photoCandidates.value = []
  modal.value = 'photo'
  error.value = ''
  photoLoading.value = true
  try {
    const result = await api('vehicles/' + vehicle.id + '/photo/search')
    photoCandidates.value = (result.results || []).map(candidate => ({ ...candidate, thumbnailFailed: false }))
    if (!photoCandidates.value.length) error.value = 'Aucune photo exploitable trouvée. Vérifiez la marque et le modèle du véhicule.'
  } catch (e) { error.value = e.message }
  finally { photoLoading.value = false }
}
async function chooseVehiclePhoto(candidate) {
  if (!photoVehicle.value) return
  saving.value = true
  error.value = ''
  try {
    await api('vehicles/' + photoVehicle.value.id + '/photo', { method: 'POST', body: JSON.stringify({ title: candidate.title }) })
    modal.value = ''
    notice.value = 'Photo du véhicule mise à jour.'
    await refresh()
  } catch (e) { error.value = e.message }
  finally { saving.value = false }
}
async function removeVehiclePhoto(vehicle) {
  if (!window.confirm('Retirer la photo de ce véhicule ?')) return
  try {
    await api('vehicles/' + vehicle.id + '/photo', { method: 'DELETE' })
    await refresh()
    notice.value = 'Photo retirée.'
  } catch (e) { error.value = e.message }
}
function openModal(type, row = null) {
  modal.value = type
  const defaults = {
    vehicleId: currentVehicle.value?.id || vehicles.value[0]?.id || '',
    brand: '', model: '', fuelType: 'Essence', engine: '', vin: '', firstRegistration: '', purchaseDate: '', purchasePrice: '', currentOdometerKm: '', vehicleNotes: '',
    date: new Date().toISOString().slice(0,10),
    serviceType: 'Entretien courant', title: '', provider: '', description: '',
    odometerKm: '', laborCents: 0, partsCents: 0, nextDueDate: '', nextDueKm: '',
    liters: '', unitPrice: '', total: '', fullTank: true, station: '',
    category: 'Autre', amount: '', notes: '', reminderType: 'Entretien', dueDate: '', dueOdometerKm: '',
    syncBudget: Boolean(budgetStatus.value.connected), budgetAccountId: budgetAccountId.value, budgetCategoryId: budgetCategoryId.value,
  }
  if (type === 'vehicle' && row) {
    form.value = {
      ...defaults,
      id: row.id,
      name: row.name || '',
      registration: row.registration || '',
      year: row.year ? Number(row.year) : '',
      brand: row.brand || '',
      model: row.model || '',
      fuelType: row.fuel_type || 'Essence',
      engine: row.engine || '',
      vin: row.vin || '',
      firstRegistration: row.first_registration || '',
      purchaseDate: row.purchase_date || '',
      purchasePrice: row.purchase_price_cents != null ? (Number(row.purchase_price_cents) / 100).toFixed(2) : '',
      currentOdometerKm: row.current_odometer_km ?? '',
      vehicleNotes: row.notes || '',
    }
  } else {
    form.value = row ? { ...defaults, ...row } : defaults
  }
  if (type === 'service' && row) {
    form.value = { ...defaults, id: row.id, vehicleId: String(row.vehicle_id), date: row.service_date || '', serviceType: row.service_type || 'Entretien courant', title: row.title || '', odometerKm: row.odometer_km ?? '', provider: row.provider || '', description: row.description || '', labor: (Number(row.labor_cents || 0) / 100).toFixed(2), parts: (Number(row.parts_cents || 0) / 100).toFixed(2), nextDueDate: row.next_due_date || '', nextDueKm: row.next_due_km ?? '' }
  }
  if (type === 'fuel' && row && row.vehicle_id) {
    form.value = { ...defaults, id: row.id, vehicleId: String(row.vehicle_id), date: row.fill_date || '', odometerKm: row.odometer_km ?? '', liters: (Number(row.liters_milli || 0) / 1000).toFixed(3), unitPrice: (Number(row.unit_price_milli || 0) / 1000).toFixed(3), total: (Number(row.total_cents || 0) / 100).toFixed(2), fullTank: Boolean(Number(row.full_tank)), station: row.station || '', notes: row.notes || '', budgetTransactionId: row.budget_transaction_id ? Number(row.budget_transaction_id) : null, syncBudget: false }
  }
  if (type === 'expense' && row) {
    form.value = { ...defaults, id: row.id, vehicleId: String(row.vehicle_id), date: row.expense_date || '', category: row.category || 'Autre', title: row.description || '', amount: (Number(row.amount_cents || 0) / 100).toFixed(2), notes: row.notes || '' }
  }
  if (type === 'reminder' && row) {
    form.value = { ...defaults, id: row.id, vehicleId: String(row.vehicle_id), title: row.title || '', reminderType: row.reminder_type || 'Entretien', dueDate: row.due_date || '', dueOdometerKm: row.due_odometer_km ?? '', notes: row.notes || '', status: row.status || 'open' }
  }
  if (type === 'fuel' && row && !row.vehicle_id) {
    form.value = {
      ...form.value,
      date: row.date || new Date().toISOString().slice(0,10),
      total: row.amount || '',
      station: row.vendor || row.description || '',
      budgetTransactionId: Number(row.id),
      syncBudget: false,
    }
  }
  error.value = ''
}
function closeModal() { if (!saving.value) modal.value = '' }
function toCents(value) { return Math.round(Number(String(value).replace(',', '.')) * 100) }
async function save() {
  saving.value = true
  error.value = ''
  try {
    const f = form.value
    notice.value = ''
    if (modal.value === 'vehicle') {
      const vehiclePayload = {
        name: f.name, registration: f.registration || null, year: f.year ? Number(f.year) : null,
        brand: f.brand || null, model: f.model || null, fuelType: f.fuelType || null, engine: f.engine || null,
        vin: f.vin || null, firstRegistration: f.firstRegistration || null, purchaseDate: f.purchaseDate || null,
        purchasePriceCents: f.purchasePrice !== '' && f.purchasePrice != null ? toCents(f.purchasePrice) : null,
        currentOdometerKm: f.currentOdometerKm !== '' && f.currentOdometerKm != null ? Number(f.currentOdometerKm) : null,
        notes: f.vehicleNotes || null,
      }
      if (f.id) {
        await api('vehicles/' + f.id, { method: 'PUT', body: JSON.stringify(vehiclePayload) })
        notice.value = 'Fiche du véhicule mise à jour.'
      } else {
        await api('vehicles', { method: 'POST', body: JSON.stringify(vehiclePayload) })
        notice.value = 'Véhicule ajouté.'
      }
    } else if (modal.value === 'service') {
      const payload = {
        vehicleId: Number(f.vehicleId), serviceDate: f.date, serviceType: f.serviceType, title: f.title,
        odometerKm: f.odometerKm ? Number(f.odometerKm) : null, provider: f.provider || null,
        description: f.description || null, laborCents: toCents(f.labor || 0), partsCents: toCents(f.parts || 0),
        nextDueDate: f.nextDueDate || null, nextDueKm: f.nextDueKm ? Number(f.nextDueKm) : null,
      }
      await api(f.id ? 'services/' + f.id : 'services', { method: f.id ? 'PUT' : 'POST', body: JSON.stringify(payload) })
      notice.value = f.id ? 'Entretien modifié.' : 'Entretien enregistré.'
    } else if (modal.value === 'fuel') {
      const litersMilli = Math.round(Number(String(f.liters).replace(',', '.')) * 1000)
      const unitPriceMilli = Math.round(Number(String(f.unitPrice).replace(',', '.')) * 1000)
      const totalCents = f.total ? toCents(f.total) : Math.round(litersMilli * unitPriceMilli / 1000)
      const fuelPayload = {
        vehicleId: Number(f.vehicleId), fillDate: f.date, odometerKm: Number(f.odometerKm),
        litersMilli, unitPriceMilli, totalCents, fullTank: Boolean(f.fullTank), station: f.station || null, notes: f.notes || null,
      }
      const savedFuel = await api(f.id ? 'fuel/' + f.id : 'fuel', { method: f.id ? 'PUT' : 'POST', body: JSON.stringify(fuelPayload) })
      if (f.budgetTransactionId) {
        await api('fuel/' + savedFuel.id + '/budget', { method: 'POST', body: JSON.stringify({ budgetTransactionId: Number(f.budgetTransactionId) }) })
        notice.value = 'Plein rapproché avec la transaction Budget existante.'
      } else if (f.syncBudget && budgetStatus.value.connected) {
        try {
          const vehicle = vehicles.value.find(v => String(v.id) === String(f.vehicleId))
          const budgetTransaction = await api('budget/transactions', { method: 'POST', body: JSON.stringify({
            accountId: Number(f.budgetAccountId), categoryId: f.budgetCategoryId ? Number(f.budgetCategoryId) : null,
            date: f.date, amount: (totalCents / 100).toFixed(2), description: 'Carburant — ' + (vehicle?.name || 'Véhicule'),
            vendor: f.station || 'Station-service', notes: 'Garage · ' + (vehicle?.name || '') + ' · ' + f.odometerKm + ' km · ' + f.liters + ' L',
          }) })
          if (budgetTransaction?.id && savedFuel?.id) await api('fuel/' + savedFuel.id + '/budget', { method: 'POST', body: JSON.stringify({ budgetTransactionId: Number(budgetTransaction.id) }) })
          notice.value = 'Plein enregistré et dépense créée dans Budget.'
        } catch (budgetError) { notice.value = 'Plein enregistré dans Garage, mais la création Budget a échoué : ' + budgetError.message }
      }
    } else if (modal.value === 'expense') {
      await api(f.id ? 'expenses/' + f.id : 'expenses', { method: f.id ? 'PUT' : 'POST', body: JSON.stringify({
        vehicleId: Number(f.vehicleId), expenseDate: f.date, category: f.category,
        description: f.title, amountCents: toCents(f.amount), notes: f.notes || null,
      }) })
      notice.value = f.id ? 'Dépense modifiée.' : 'Dépense enregistrée.'
    } else if (modal.value === 'reminder') {
      await api(f.id ? 'reminders/' + f.id : 'reminders', { method: f.id ? 'PUT' : 'POST', body: JSON.stringify({
        vehicleId: Number(f.vehicleId), title: f.title, reminderType: f.reminderType,
        dueDate: f.dueDate || null, dueOdometerKm: f.dueOdometerKm ? Number(f.dueOdometerKm) : null, notes: f.notes || null, status: f.status || 'open',
      }) })
      notice.value = f.id ? 'Rappel modifié.' : 'Rappel programmé.'
    }
    modal.value = ''
    if (!notice.value) notice.value = 'Enregistrement effectué.'
    await refresh()
  } catch (e) { error.value = e.message || 'Enregistrement impossible.' }
  finally { saving.value = false }
}
async function setReminderStatus(row, status) {
  try {
    await api('reminders/' + row.id, { method: 'PUT', body: JSON.stringify({
      vehicleId: Number(row.vehicle_id), title: row.title, reminderType: row.reminder_type,
      dueDate: row.due_date || null, dueOdometerKm: row.due_odometer_km ? Number(row.due_odometer_km) : null,
      notes: row.notes || null, status,
    }) })
    await refresh()
    notice.value = status === 'done' ? 'Échéance marquée comme terminée.' : 'Échéance réactivée.'
  } catch (e) { error.value = e.message }
}
async function remove(type, id) {
  if (!window.confirm('Confirmer la suppression de cet élément ?')) return
  try { await api(type + '/' + id, { method: 'DELETE' }); await refresh(); notice.value = 'Élément supprimé.' }
  catch (e) { error.value = e.message }
}
function exportCsv() {
  const rows = [
    ['Type','Date','Véhicule','Description','Catégorie','Kilométrage','Volume (L)','Prix/L (€)','Montant (€)','Notes'],
    ...services.value.filter(x => selectedVehicle.value === 'all' || String(x.vehicle_id) === String(selectedVehicle.value)).map(x => ['Entretien',x.service_date,vehicleName(x.vehicle_id),x.title,x.service_type,x.odometer_km || '', '', '',(Number(x.total_cents||0)/100).toFixed(2),x.description || '']),
    ...fuelEntries.value.filter(x => selectedVehicle.value === 'all' || String(x.vehicle_id) === String(selectedVehicle.value)).map(x => ['Carburant',x.fill_date,vehicleName(x.vehicle_id),x.station || 'Plein','',x.odometer_km,(Number(x.liters_milli||0)/1000).toFixed(3),(Number(x.unit_price_milli||0)/1000).toFixed(3),(Number(x.total_cents||0)/100).toFixed(2),x.notes || '']),
    ...expenses.value.filter(x => selectedVehicle.value === 'all' || String(x.vehicle_id) === String(selectedVehicle.value)).map(x => ['Dépense',x.expense_date,vehicleName(x.vehicle_id),x.description,x.category,'','','',(Number(x.amount_cents||0)/100).toFixed(2),x.notes || '']),
    ...reminders.value.filter(x => selectedVehicle.value === 'all' || String(x.vehicle_id) === String(selectedVehicle.value)).map(x => ['Rappel',x.due_date || '',vehicleName(x.vehicle_id),x.title,x.reminder_type,x.due_odometer_km || '','','','',x.notes || '']),
  ]
  const csv = '\uFEFF' + rows.map(row => row.map(value => '"' + String(value ?? '').replaceAll('"','""') + '"').join(';')).join('\r\n')
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a')
  link.href = url
  link.download = 'garage-export-' + new Date().toISOString().slice(0,10) + '.csv'
  link.click()
  URL.revokeObjectURL(url)
}
async function uploadDocument() {
  const file = documentFile.value?.files?.[0]
  if (!file) { error.value = 'Choisissez un fichier.'; return }
  if (!documentVehicleId.value) { error.value = 'Choisissez un véhicule.'; return }
  if (documentTargetType.value !== 'vehicle' && !documentTargetId.value) { error.value = 'Choisissez une opération à laquelle rattacher le document.'; return }
  documentUploading.value = true; error.value = ''
  const data = new FormData()
  data.append('file', file)
  data.append('vehicleId', String(documentVehicleId.value))
  data.append('targetType', documentTargetType.value)
  if (documentTargetType.value !== 'vehicle') data.append('targetId', documentTargetId.value)
  data.append('label', documentLabel.value)
  try {
    const response = await fetch(apiUrl('documents'), { method:'POST', headers:{Accept:'application/json','OCS-APIRequest':'true'}, body:data })
    const json = await response.json()
    if (!response.ok || json?.ocs?.meta?.status === 'failure') throw new Error(json?.ocs?.data?.message || json?.ocs?.meta?.message || 'Échec du transfert')
    notice.value = 'Document ajouté à Nextcloud Files.'
    documentFile.value.value = ''; documentLabel.value = ''; documentTargetId.value = ''
    await refresh()
  } catch(e) { error.value = e.message }
  finally { documentUploading.value = false }
}
const documentUrl = doc => OC.generateUrl('/apps/files/?dir=' + encodeURIComponent('/' + doc.file_path.split('/').slice(0,-1).join('/')) + '&openfile=' + encodeURIComponent(doc.file_id))
async function removeDocument(doc) {
  if (!window.confirm('Retirer ce document de Garage ? Le fichier original restera dans Nextcloud Files.')) return
  try { await api('documents/' + doc.id,{method:'DELETE'}); await refresh(); notice.value='Référence retirée. Le fichier original est conservé.' }
  catch(e) { error.value=e.message }
}
function navTo(id) { recordSearch.value = ''; page.value = id; error.value = ''; notice.value = ''; if (id === 'fuel' && budgetStatus.value.connected) loadBudgetTransactions() }
onMounted(async () => { await refresh(); await loadBudget() })
</script>

<template>
  <div class="garage-app">
    <aside class="garage-sidebar">
      <div class="garage-brand"><span class="brand-mark">G</span><span>GARAGE<span class="brand-dot">.</span></span></div>
      <div class="sidebar-caption">ESPACE AUTOMOBILE</div>
      <nav class="garage-nav" aria-label="Navigation Garage">
        <button v-for="item in nav" :key="item.id" :class="{ active: page === item.id }" @click="navTo(item.id)">
          <span class="nav-icon">{{ item.icon }}</span><span>{{ item.label }}</span>
          <i v-if="item.id === 'reminders' && reminders.length" class="nav-count">{{ reminders.length }}</i>
        </button>
      </nav>
      <div class="sidebar-bottom">
        <div class="sidebar-user"><span class="user-avatar">L</span><span><b>Mon espace</b><small>Personnel</small></span></div>
        <span class="sidebar-version">GARAGE · 0.11.1</span>
      </div>
    </aside>

    <main class="garage-main">
      <header class="topbar">
        <div class="breadcrumb"><span>Garage</span><b>/</b>{{ nav.find(x => x.id === page)?.label }}</div>
        <div class="topbar-actions">
          <label class="vehicle-filter"><span>Véhicule</span>
            <select v-model="selectedVehicle"><option value="all">Tout le parc</option><option v-for="v in vehicles" :key="v.id" :value="String(v.id)">{{ v.name }}</option></select>
          </label>
          <button class="icon-button" @click="refresh" title="Actualiser">↻</button><button class="secondary-button export-button" @click="exportCsv" :disabled="loading || !vehicles.length">Exporter CSV</button>
          <button class="top-add" @click="openModal('vehicle')">＋ Ajouter</button>
        </div>
      </header>

      <div v-if="error" class="app-alert error" role="alert"><span>!</span>{{ error }}<button @click="error = ''">×</button></div>
      <div v-if="notice" class="app-alert success" role="status"><span>✓</span>{{ notice }}<button @click="notice = ''">×</button></div>

      <section v-if="page === 'dashboard'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">VOTRE ESPACE PERSONNEL</span><h1>Bonjour, bienvenue dans votre garage.</h1><p>Le suivi complet de vos véhicules, de leur entretien et de vos dépenses.</p></div><button class="primary-button" @click="openModal('service')">＋ Enregistrer un entretien</button></div>
        <div class="metric-grid">
          <article class="metric-card"><span class="metric-icon blue">🚘</span><div><small>PARC ACTIF</small><strong>{{ vehicles.length }}</strong><em>véhicule(s)</em></div></article>
          <article class="metric-card"><span class="metric-icon amber">🔧</span><div><small>ÉCHÉANCES OUVERTES</small><strong>{{ reminders.filter(r => r.status === 'open').length }}</strong><em>à suivre</em></div></article>
          <article class="metric-card"><span class="metric-icon green">€</span><div><small>DÉPENSES CETTE ANNÉE</small><strong>{{ money(yearCosts) }}</strong><em>hors coûts non renseignés</em></div></article>
          <article class="metric-card"><span class="metric-icon violet">⛽</span><div><small>CARBURANT CETTE ANNÉE</small><strong>{{ money(yearFuel) }}</strong><em>enregistré dans Garage</em></div></article>
        </div>

        <div class="dashboard-feature-grid">
          <section class="panel vehicle-showcase">
            <div class="panel-title"><div><span class="eyebrow">VOTRE PARC</span><h2>{{ currentVehicle?.name || 'Sélection du véhicule' }}</h2></div><span class="live-pill"><i></i> ACTIF</span></div>
            <div v-if="currentVehicle" class="showcase-body">
              <div class="vehicle-visual"><div class="vehicle-glow"></div><img v-if="currentVehicle.photo_url" :src="currentVehicle.photo_url" :alt="[currentVehicle.brand,currentVehicle.model].filter(Boolean).join(' ') || currentVehicle.name" class="showcase-photo" @error="$event.target.hidden = true; $event.target.nextElementSibling.hidden = false"><div class="vehicle-silhouette" :hidden="Boolean(currentVehicle.photo_url)">🚘</div><span class="visual-caption">{{ [currentVehicle.brand,currentVehicle.model].filter(Boolean).join(' ') || 'VÉHICULE PERSONNEL' }}</span></div>
              <div class="vehicle-identity"><span class="eyebrow">VÉHICULE SÉLECTIONNÉ</span><h3>{{ currentVehicle.brand || currentVehicle.name }}</h3><p>{{ currentVehicle.model || currentVehicle.registration || 'Fiche à compléter' }}</p><div class="identity-specs"><span><small>IMMATRICULATION</small><b>{{ currentVehicle.registration || '—' }}</b></span><span><small>ANNÉE</small><b>{{ currentVehicle.year || '—' }}</b></span><span><small>KILOMÉTRAGE</small><b>{{ currentVehicle.current_odometer_km ? Number(currentVehicle.current_odometer_km).toLocaleString('fr-FR') + ' km' : 'À renseigner' }}</b></span></div><button class="subtle-button" @click="navTo('vehicles')">Voir la fiche véhicule →</button></div>
            </div>
            <div v-else class="empty-inline"><span>🚘</span><b>Ajoutez votre premier véhicule</b><button class="primary-button" @click="openModal('vehicle')">Ajouter un véhicule</button></div>
            <div v-if="vehicles.length > 1" class="vehicle-selector"><button v-for="v in vehicles" :key="v.id" :class="{ selected: String(v.id) === String(selectedVehicle) }" @click="selectedVehicle = String(v.id)">{{ v.name }}</button></div>
          </section>

          <section class="panel next-service">
            <div class="panel-title"><div><span class="eyebrow">À NE PAS OUBLIER</span><h2>Prochaines échéances</h2></div><button class="text-link" @click="navTo('reminders')">Tout voir →</button></div>
            <div v-if="filtered(reminders).length" class="reminder-list">
              <div v-for="r in filtered(reminders).slice(0,4)" :key="r.id" class="reminder-row"><span class="reminder-symbol">◷</span><div class="reminder-copy"><b>{{ r.title }}</b><small>{{ vehicleName(r.vehicle_id) }} · {{ r.due_odometer_km ? Number(r.due_odometer_km).toLocaleString('fr-FR') + ' km' : dateLabel(r.due_date) }}</small></div><span class="reminder-status">{{ r.status === 'open' ? 'À venir' : r.status }}</span></div>
            </div>
            <div v-else class="panel-empty">Aucune échéance enregistrée.<button class="subtle-button" @click="openModal('reminder')">＋ Programmer une échéance</button></div>
            <button v-if="filtered(reminders).length" class="panel-add" @click="openModal('reminder')">＋ Ajouter une échéance</button>
            <div v-if="serviceFollowUps.length" class="service-followups">
              <div class="eyebrow">ISSUES DU CARNET D’ENTRETIEN</div>
              <div class="reminder-list">
                <div v-for="s in serviceFollowUps.slice(0,4)" :key="'service-due-'+s.id" class="reminder-row">
                  <span class="reminder-symbol">🔧</span>
                  <div class="reminder-copy"><b>{{ s.title }}</b><small>{{ vehicleName(s.vehicle_id) }} · {{ s.followUpDetail }}</small></div>
                  <span :class="['reminder-status','status-'+s.followUpTone]">{{ s.followUpLabel }}</span>
                  <button class="row-edit" @click="openModal('service',s)" title="Modifier l’entretien">✎</button>
                </div>
              </div>
            </div>
          </section>
        </div>

        <div class="dashboard-lower-grid">
          <section class="panel">
            <div class="panel-title"><div><span class="eyebrow">HISTORIQUE</span><h2>Derniers entretiens</h2></div><button class="text-link" @click="navTo('maintenance')">Historique complet →</button></div>
            <div v-if="filtered(dashboard.recentServices || []).length" class="data-table-wrap"><table class="data-table"><thead><tr><th>DATE</th><th>INTERVENTION</th><th>VÉHICULE</th><th>COÛT</th></tr></thead><tbody><tr v-for="s in filtered(dashboard.recentServices || []).slice(0,5)" :key="s.id"><td>{{ dateLabel(s.service_date) }}</td><td><b>{{ s.title }}</b><small>{{ s.service_type }}</small></td><td>{{ vehicleName(s.vehicle_id) }}</td><td class="amount">{{ money(s.total_cents) }}</td></tr></tbody></table></div>
            <div v-else class="panel-empty">Votre historique d'entretien apparaîtra ici.<button class="subtle-button" @click="openModal('service')">＋ Ajouter un entretien</button></div>
          </section>
          <section class="panel budget-panel">
            <div class="panel-title"><div><span class="eyebrow">BUDGET AUTOMOBILE</span><h2>Coûts de l'année</h2></div><span class="budget-badge">EUR</span></div>
            <div class="budget-total">{{ money(yearCosts) }}<small>total enregistré</small></div>
            <div class="cost-bar"><span class="fuel-bar" :style="{ width: yearCosts ? (yearFuel / yearCosts * 100) + '%' : '0%' }"></span></div>
            <div class="cost-legend"><span><i class="fuel-dot"></i> Carburant <b>{{ money(yearFuel) }}</b></span><span><i class="other-dot"></i> Autres dépenses <b>{{ money(dashboard.stats?.annualExpensesCents || 0) }}</b></span></div>
            <button class="subtle-button" @click="navTo('expenses')">Consulter les dépenses →</button>
          </section>
        </div>
      </section>

      <section v-else-if="page === 'vehicles'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">VOTRE PARC AUTOMOBILE</span><h1>Mes véhicules</h1><p>Chaque véhicule dispose de son historique, ses entretiens et ses coûts.</p></div><button class="primary-button" @click="openModal('vehicle')">＋ Nouveau véhicule</button></div>
        <div class="list-toolbar"><input v-model="search" placeholder="Rechercher un véhicule…"><span>{{ visibleVehicles.length }} véhicule(s)</span></div>
        <div class="vehicle-cards"><article v-for="v in visibleVehicles" :key="v.id" class="vehicle-card"><div class="vehicle-card-art"><img v-if="v.photo_url" :src="v.photo_url" :alt="[v.brand,v.model].filter(Boolean).join(' ') || v.name" loading="lazy" @error="$event.target.hidden = true; $event.target.nextElementSibling.hidden = false"><span :hidden="Boolean(v.photo_url)">🚘</span><small>{{ v.brand || 'VÉHICULE' }}</small></div><div class="vehicle-card-content"><div class="vehicle-card-title-row"><div><span class="live-pill"><i></i> ACTIF</span><h3>{{ v.name }}</h3></div><button type="button" class="edit-vehicle-button" @click="openModal('vehicle', v)">✎ Modifier la fiche</button></div><p>{{ [v.brand,v.model].filter(Boolean).join(' ') || 'Marque et modèle à compléter' }}</p><div class="vehicle-card-meta"><span><small>IMMATRICULATION</small><b>{{ v.registration || '—' }}</b></span><span><small>ANNÉE</small><b>{{ v.year || '—' }}</b></span><span><small>KILOMÉTRAGE</small><b>{{ v.current_odometer_km ? Number(v.current_odometer_km).toLocaleString('fr-FR') + ' km' : '—' }}</b></span></div><div class="vehicle-card-actions"><button class="subtle-button" @click="selectedVehicle = String(v.id); navTo('dashboard')">Ouvrir →</button><button class="subtle-button" @click="openPhotoSearch(v)">{{ v.photo_url ? 'Changer la photo' : 'Trouver une photo' }}</button></div><small v-if="v.photo_license" class="photo-credit">Image : {{ v.photo_author || 'Auteur non renseigné' }} · {{ v.photo_license }} <a v-if="v.photo_page_url" :href="v.photo_page_url" target="_blank" rel="noopener noreferrer">Source</a></small><button v-if="v.photo_url" class="text-link photo-remove" @click="removeVehiclePhoto(v)">Retirer la photo</button></div></article></div>
        <div v-if="!vehicles.length && !loading" class="large-empty"><span>🚘</span><h2>Votre garage commence ici</h2><p>Ajoutez un véhicule pour enregistrer son entretien, ses pleins et toutes ses dépenses.</p><button class="primary-button" @click="openModal('vehicle')">Ajouter mon premier véhicule</button></div>
      </section>

      <section v-else-if="page === 'maintenance'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">CARNET D'ENTRETIEN</span><h1>Entretiens & réparations</h1><p>Historique des interventions, coûts et prochaines échéances kilométriques.</p></div><button class="primary-button" @click="openModal('service')">＋ Enregistrer un entretien</button></div>
        <div class="metric-grid compact"><article class="metric-card"><span class="metric-icon blue">🔧</span><div><small>INTERVENTIONS</small><strong>{{ filtered(services).length }}</strong><em>enregistrées</em></div></article><article class="metric-card"><span class="metric-icon green">€</span><div><small>COÛT TOTAL</small><strong>{{ money(filtered(services).reduce((a,x)=>a+Number(x.total_cents||0),0)) }}</strong><em>historique visible</em></div></article><article class="metric-card"><span class="metric-icon amber">◷</span><div><small>À PLANIFIER</small><strong>{{ filtered(services).filter(x=>x.next_due_date||x.next_due_km).length }}</strong><em>prochaines échéances</em></div></article></div>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">JOURNAL TECHNIQUE</span><h2>Historique des interventions</h2></div><input v-model="recordSearch" class="table-search" placeholder="Rechercher une intervention…"></div><div v-if="searched(services,['title','service_type','provider','description']).length" class="data-table-wrap"><table class="data-table"><thead><tr><th>DATE</th><th>VÉHICULE / OPÉRATION</th><th>KILOMÉTRAGE</th><th>PRESTATAIRE</th><th>PROCHAIN ENTRETIEN</th><th>COÛT</th><th></th></tr></thead><tbody><tr v-for="s in searched(services,['title','service_type','provider','description'])" :key="s.id"><td>{{ dateLabel(s.service_date) }}</td><td><b>{{ s.title }}</b><small>{{ s.service_type }} · {{ vehicleName(s.vehicle_id) }}</small></td><td>{{ s.odometer_km ? Number(s.odometer_km).toLocaleString('fr-FR') + ' km' : '—' }}</td><td>{{ s.provider || '—' }}</td><td>{{ s.next_due_km ? Number(s.next_due_km).toLocaleString('fr-FR') + ' km' : dateLabel(s.next_due_date) }}</td><td class="amount">{{ money(s.total_cents) }}</td><td class="row-actions"><button class="row-edit" @click="openModal('service',s)" title="Modifier">✎</button><button class="row-delete" @click="remove('services',s.id)" title="Supprimer">×</button></td></tr></tbody></table></div><div v-else class="panel-empty">Aucune intervention enregistrée.<button class="subtle-button" @click="openModal('service')">＋ Ajouter la première intervention</button></div></section>
      </section>

      <section v-else-if="page === 'fuel'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">SUIVI DE CONSOMMATION</span><h1>Carburant</h1><p>Historique des pleins, prix au litre et consommation moyenne.</p></div><button class="primary-button" @click="openModal('fuel')">＋ Enregistrer un plein</button></div>
        <div class="metric-grid compact"><article class="metric-card"><span class="metric-icon violet">⛽</span><div><small>VOLUME ENREGISTRÉ</small><strong>{{ (filtered(fuelEntries).reduce((a,x)=>a+Number(x.liters_milli||0),0)/1000).toLocaleString('fr-FR',{maximumFractionDigits:1}) }} L</strong><em>tous les pleins</em></div></article><article class="metric-card"><span class="metric-icon green">€</span><div><small>DÉPENSE CARBURANT</small><strong>{{ money(filtered(fuelEntries).reduce((a,x)=>a+Number(x.total_cents||0),0)) }}</strong><em>historique enregistré</em></div></article><article class="metric-card"><span class="metric-icon blue">◷</span><div><small>NOMBRE DE PLEINS</small><strong>{{ filtered(fuelEntries).length }}</strong><em>enregistrés</em></div></article><article class="metric-card"><span class="metric-icon green">↗</span><div><small>CONSOMMATION MOYENNE</small><strong>{{ averageConsumption === null ? '—' : averageConsumption.toFixed(1).replace('.',',') + ' L' }}</strong><em>{{ averageConsumption === null ? 'Deux pleins complets requis' : 'aux 100 kilomètres' }}</em></div></article></div>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">CARNET DE CARBURANT</span><h2>Historique des pleins</h2></div><input v-model="recordSearch" class="table-search" placeholder="Rechercher un plein…"><button v-if="budgetStatus.connected" class="primary-button" @click="openBudgetImport">↓ Importer depuis Budget</button><span v-else class="budget-badge">Budget compatible</span></div><div v-if="searched(fuelEntries,['station','notes']).length" class="data-table-wrap"><table class="data-table"><thead><tr><th>DATE</th><th>VÉHICULE</th><th>KILOMÉTRAGE</th><th>VOLUME</th><th>PRIX / L</th><th>STATION</th><th>TOTAL</th><th></th></tr></thead><tbody><tr v-for="f in searched(fuelEntries,['station','notes'])" :key="f.id"><td>{{ dateLabel(f.fill_date) }}</td><td>{{ vehicleName(f.vehicle_id) }}</td><td>{{ Number(f.odometer_km).toLocaleString('fr-FR') }} km</td><td>{{ (Number(f.liters_milli)/1000).toFixed(2).replace('.',',') }} L</td><td>{{ (Number(f.unit_price_milli)/1000).toLocaleString('fr-FR',{style:'currency',currency:'EUR'}) }}</td><td>{{ f.station || '—' }}</td><td class="amount">{{ money(f.total_cents) }}</td><td class="row-actions"><button class="row-edit" @click="openModal('fuel',f)" title="Modifier">✎</button><button class="row-delete" @click="remove('fuel',f.id)" title="Supprimer">×</button></td></tr></tbody></table></div><div v-else class="panel-empty">Aucun plein enregistré. Ajoutez vos pleins pour calculer la consommation et le coût au kilomètre.<button class="subtle-button" @click="openModal('fuel')">＋ Enregistrer un plein</button></div></section>
        <section v-if="budgetStatus.connected && budgetImportVisible" class="panel budget-import-panel"><div class="panel-title"><div><span class="eyebrow">IMPORT BANCAIRE</span><h2>Importer des transactions Budget</h2></div><span class="budget-badge">{{ unlinkedBudgetTransactions.length }} disponible(s)</span></div><p class="import-help">Sélectionnez un ou plusieurs comptes, puis choisissez une dépense à convertir en plein. Garage conserve la transaction d'origine dans Budget et enregistre son identifiant pour éviter tout doublon. Les litres, le prix au litre et le kilométrage seront à compléter.</p><div class="budget-import-filters"><div class="budget-account-filter"><b>Comptes à consulter</b><div class="budget-account-actions"><button type="button" class="text-link" @click="selectedBudgetAccountIds = eligibleBudgetAccounts.map(a => String(a.id))">Tout sélectionner</button><button type="button" class="text-link" @click="selectedBudgetAccountIds = []">Tout désélectionner</button></div><label v-for="a in eligibleBudgetAccounts" :key="a.id" class="check-label"><input v-model="selectedBudgetAccountIds" type="checkbox" :value="String(a.id)"> {{ a.name }} · {{ a.currency }}</label><small v-if="!eligibleBudgetAccounts.length">Aucun compte EUR ouvert et personnel n'est disponible.</small></div><div class="budget-import-search"><label>Recherche<input v-model.trim="budgetImportSearch" type="search" placeholder="Station, libellé…"></label><div class="form-grid"><label>Depuis<input v-model="budgetImportFrom" type="date"></label><label>Jusqu'au<input v-model="budgetImportTo" type="date"></label></div><button class="secondary-button" :disabled="budgetTransactionsLoading" @click="loadBudgetTransactions">{{ budgetTransactionsLoading ? 'Actualisation…' : 'Actualiser les transactions ↻' }}</button></div></div><div v-if="budgetTransactionsLoading" class="panel-empty">Lecture des transactions Budget…</div><div v-else-if="unlinkedBudgetTransactions.length" class="data-table-wrap"><table class="data-table"><thead><tr><th>DATE</th><th>LIBELLÉ</th><th>COMPTE</th><th>MONTANT</th><th></th></tr></thead><tbody><tr v-for="t in unlinkedBudgetTransactions" :key="t.id"><td>{{ dateLabel(t.date) }}</td><td><b>{{ t.description }}</b><small>{{ t.vendor || '' }} <span v-if="t.has_receipt" class="budget-receipt-badge" title="Justificatif disponible dans Budget">📎 Justificatif</span></small><small v-if="Array.isArray(t.tags) && t.tags.length" class="budget-tag-list">{{ t.tags.map(tag => typeof tag === 'string' ? tag : tag.name).filter(Boolean).join(' · ') }}</small></td><td>{{ t.account_name || eligibleBudgetAccounts.find(a => String(a.id) === String(t.account_id ?? t.accountId))?.name || 'Budget' }}</td><td class="amount">{{ Number(t.amount).toLocaleString('fr-FR',{style:'currency',currency:t.account_currency || 'EUR'}) }}</td><td><button class="subtle-button" @click="openModal('fuel',t)">Compléter et importer →</button></td></tr></tbody></table><button v-if="budgetTransactionsHasMore" class="secondary-button budget-load-more" :disabled="budgetTransactionsLoading" @click="loadBudgetTransactions(false)">{{ budgetTransactionsLoading ? 'Chargement…' : 'Charger les transactions suivantes' }}</button></div><div v-else class="panel-empty">Aucune transaction à importer pour ces filtres. Les transactions déjà associées à un plein sont masquées.</div></section>
        <section class="integration-callout"><span class="integration-logo">B</span><div><b>Synchronisation avec Budget</b><p>Récupérez les paiements carte déjà importés par Budget et associez-les à vos pleins pour éviter les doubles saisies.</p></div><button class="subtle-button" @click="navTo('settings')">Configurer →</button></section>
      </section>

      <section v-else-if="page === 'expenses'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">PILOTAGE FINANCIER</span><h1>Dépenses automobiles</h1><p>Suivez le coût réel de possession et d'utilisation de chaque véhicule.</p></div><button class="primary-button" @click="openModal('expense')">＋ Ajouter une dépense</button></div>
        <div class="metric-grid compact"><article class="metric-card"><span class="metric-icon green">€</span><div><small>TOTAL ENREGISTRÉ</small><strong>{{ money(filtered(expenses).reduce((a,x)=>a+Number(x.amount_cents||0),0)) }}</strong><em>hors carburant</em></div></article><article class="metric-card"><span class="metric-icon blue">▤</span><div><small>OPÉRATIONS</small><strong>{{ filtered(expenses).length }}</strong><em>enregistrées</em></div></article><article class="metric-card"><span class="metric-icon amber">🚘</span><div><small>VÉHICULES CONCERNÉS</small><strong>{{ new Set(filtered(expenses).map(x=>x.vehicle_id)).size }}</strong><em>avec dépenses</em></div></article></div>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">REGISTRE FINANCIER</span><h2>Mes dépenses</h2></div><input v-model="recordSearch" class="table-search" placeholder="Rechercher une dépense…"></div><div v-if="searched(expenses,['description','category','notes']).length" class="data-table-wrap"><table class="data-table"><thead><tr><th>DATE</th><th>DESCRIPTION</th><th>CATÉGORIE</th><th>VÉHICULE</th><th>MONTANT</th><th></th></tr></thead><tbody><tr v-for="e in searched(expenses,['description','category','notes'])" :key="e.id"><td>{{ dateLabel(e.expense_date) }}</td><td><b>{{ e.description }}</b></td><td><span class="category-chip">{{ e.category }}</span></td><td>{{ vehicleName(e.vehicle_id) }}</td><td class="amount">{{ money(e.amount_cents) }}</td><td class="row-actions"><button class="row-edit" @click="openModal('expense',e)" title="Modifier">✎</button><button class="row-delete" @click="remove('expenses',e.id)" title="Supprimer">×</button></td></tr></tbody></table></div><div v-else class="panel-empty">Aucune dépense enregistrée.<button class="subtle-button" @click="openModal('expense')">＋ Ajouter une dépense</button></div></section>
      </section>

      <section v-else-if="page === 'reminders'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">PLANIFICATION</span><h1>Échéances & rappels</h1><p>Ne ratez plus un entretien, un contrôle technique ou une échéance administrative.</p></div><button class="primary-button" @click="openModal('reminder')">＋ Programmer un rappel</button></div>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">AGENDA AUTOMOBILE</span><h2>Échéances programmées</h2></div><input v-model="recordSearch" class="table-search" placeholder="Rechercher un rappel…"></div><div v-if="searched(reminders,['title','reminder_type','notes']).length" class="reminder-list large"><div v-for="r in searched(reminders,['title','reminder_type','notes'])" :key="r.id" class="reminder-row"><span class="reminder-symbol">◷</span><div class="reminder-copy"><b>{{ r.title }}</b><small>{{ r.reminder_type }} · {{ vehicleName(r.vehicle_id) }}</small></div><span class="reminder-date">{{ r.due_odometer_km ? Number(r.due_odometer_km).toLocaleString('fr-FR') + ' km' : dateLabel(r.due_date) }}</span><span :class="['reminder-status', 'status-'+reminderState(r).tone]">{{ reminderState(r).label }}</span><button class="row-edit" @click="openModal('reminder',r)" title="Modifier">✎</button><button class="subtle-button reminder-complete" @click="setReminderStatus(r, r.status === 'done' ? 'open' : 'done')">{{ r.status === 'done' ? 'Réactiver' : 'Terminer' }}</button><button class="row-delete" @click="remove('reminders',r.id)">×</button></div></div><div v-else class="panel-empty">Aucun rappel programmé.<button class="subtle-button" @click="openModal('reminder')">＋ Programmer une échéance</button></div></section>
      </section>

      <section v-else-if="page === 'statistics'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">ANALYSE DU PARC</span><h1>Statistiques avancées</h1><p>Coût d'utilisation, kilométrage suivi et évolution annuelle par véhicule.</p></div><button class="secondary-button" @click="exportCsv">Exporter les données ↗</button></div>
        <div class="metric-grid compact">
          <article class="metric-card"><span class="metric-icon green">€</span><div><small>COÛTS CUMULÉS</small><strong>{{ money(vehicleAnalytics.reduce((a,x)=>a+x.total,0)) }}</strong><em>carburant + entretien + dépenses</em></div></article>
          <article class="metric-card"><span class="metric-icon violet">↗</span><div><small>COÛT MOYEN AU KM</small><strong>{{ vehicleAnalytics.some(x=>x.costPerKm!==null) ? (vehicleAnalytics.filter(x=>x.costPerKm!==null).reduce((a,x)=>a+x.total,0)/100/vehicleAnalytics.filter(x=>x.costPerKm!==null).reduce((a,x)=>a+x.distance,0)).toLocaleString('fr-FR',{style:'currency',currency:'EUR',maximumFractionDigits:3}) : '—' }}</strong><em>sur la distance enregistrée</em></div></article>
          <article class="metric-card"><span class="metric-icon blue">◷</span><div><small>KILOMÈTRES SUIVIS</small><strong>{{ vehicleAnalytics.reduce((a,x)=>a+x.distance,0).toLocaleString('fr-FR') }} km</strong><em>écart premier relevé / compteur actuel</em></div></article>
          <article class="metric-card"><span class="metric-icon amber">!</span><div><small>ÉCHÉANCES À TRAITER</small><strong>{{ reminders.filter(r=>r.status==='open' && ['late','soon'].includes(reminderState(r).tone)).length }}</strong><em>retard ou échéance proche</em></div></article>
        </div>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">COÛT PAR VÉHICULE</span><h2>Coût d'utilisation</h2></div></div><div class="data-table-wrap"><table class="data-table"><thead><tr><th>VÉHICULE</th><th>DISTANCE SUIVIE</th><th>CARBURANT</th><th>ENTRETIEN</th><th>AUTRES</th><th>COÛT TOTAL</th><th>COÛT / KM</th></tr></thead><tbody><tr v-for="v in vehicleAnalytics" :key="v.id"><td><b>{{ v.name }}</b><small>{{ v.registration || v.model || '—' }}</small></td><td>{{ v.distance ? v.distance.toLocaleString('fr-FR')+' km' : '—' }}</td><td>{{ money(v.fuelTotal) }}</td><td>{{ money(v.serviceTotal) }}</td><td>{{ money(v.otherTotal) }}</td><td class="amount">{{ money(v.total) }}</td><td class="amount">{{ v.costPerKm===null ? '—' : v.costPerKm.toLocaleString('fr-FR',{style:'currency',currency:'EUR',maximumFractionDigits:3})+'/km' }}</td></tr></tbody></table></div><p class="stats-footnote">Le coût au kilomètre utilise les opérations saisies dans Garage et la distance entre le premier kilométrage disponible (plein ou entretien) et le compteur actuel du véhicule. Prix d'achat et coûts non renseignés exclus.</p></section>
        <div class="dashboard-lower-grid">
          <section class="panel"><div class="panel-title"><div><span class="eyebrow">ÉVOLUTION</span><h2>Dépenses par année</h2></div></div><div v-if="annualTrend.length" class="annual-trend"><div v-for="item in annualTrend" :key="item.year" class="annual-trend-row"><div><b>{{ item.year }}</b><strong>{{ item.amountLabel }}</strong></div><div class="stats-track"><span :style="{width:item.percent+'%'}"></span></div></div></div><div v-else class="panel-empty">Aucune dépense enregistrée.</div></section>
          <section class="panel"><div class="panel-title"><div><span class="eyebrow">RÉPARTITION</span><h2>Structure des coûts</h2></div></div><div v-if="expenseBreakdown.length" class="stats-breakdown"><div v-for="item in expenseBreakdown" :key="item.label" class="stats-breakdown-row"><div><b>{{ item.label }}</b><strong>{{ money(item.amount) }}</strong></div><div class="stats-track"><span :class="item.color" :style="{width:item.percent+'%'}"></span></div><small>{{ item.percent.toFixed(1).replace('.',',') }} %</small></div></div><div v-else class="panel-empty">Les statistiques apparaîtront lorsque tu auras enregistré des opérations.</div></section>
        </div>
      </section>

      <section v-else-if="page === 'documents'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">DOSSIER NUMÉRIQUE NEXTCLOUD</span><h1>Documents</h1><p>Ajoutez des factures et justificatifs dans vos fichiers Nextcloud et rattachez-les à vos véhicules ou opérations.</p></div></div>
        <section class="panel document-upload-panel"><div class="panel-title"><div><span class="eyebrow">NOUVEAU DOCUMENT</span><h2>Ajouter un justificatif</h2></div><span class="budget-badge">15 Mo maximum</span></div>
          <div class="document-upload-grid">
            <label>Véhicule<select v-model="documentVehicleId"><option v-for="v in vehicles" :key="v.id" :value="String(v.id)">{{ v.name }}</option></select></label>
            <label>Rattachement<select v-model="documentTargetType"><option value="vehicle">Dossier du véhicule</option><option value="service">Entretien</option><option value="expense">Dépense</option></select></label>
            <label v-if="documentTargetType!=='vehicle'">Opération<select v-model="documentTargetId"><option value="">Choisir…</option><option v-for="x in (documentTargetType==='service'?services:expenses).filter(x=>String(x.vehicle_id)===String(documentVehicleId))" :key="x.id" :value="String(x.id)">{{ x.title || x.description }} · {{ dateLabel(x.service_date || x.expense_date) }}</option></select></label>
            <label>Libellé (facultatif)<input v-model="documentLabel" placeholder="Ex. Facture vidange décembre"></label>
            <label class="document-file-input">Fichier<input ref="documentFile" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.txt,.doc,.docx,.xls,.xlsx" /></label>
            <button class="primary-button" :disabled="documentUploading || !vehicles.length" @click="uploadDocument">{{ documentUploading ? 'Envoi vers Nextcloud…' : 'Ajouter le document' }}</button>
          </div>
          <p class="document-upload-note">Le fichier est copié dans votre espace Nextcloud, dans <b>Fichiers / Garage / vehicule-ID</b>. Retirer un document de Garage ne supprime jamais le fichier original.</p>
        </section>
        <section class="panel"><div class="panel-title"><div><span class="eyebrow">ARCHIVES</span><h2>Mes documents</h2></div><span class="budget-badge">{{ filtered(documents).length }} fichier(s)</span></div>
          <div v-if="filtered(documents).length" class="document-list"><article v-for="doc in filtered(documents)" :key="doc.id" class="document-row"><span class="document-file-icon">{{ doc.mime_type==='application/pdf'?'PDF':doc.mime_type.startsWith('image/')?'IMG':'DOC' }}</span><div class="document-row-copy"><b>{{ doc.label || doc.file_name }}</b><small>{{ vehicleName(doc.vehicle_id) }} · {{ doc.file_name }}</small><small>{{ doc.target_type==='vehicle'?'Dossier véhicule':doc.target_type==='service'?'Entretien':'Dépense' }} · {{ (Number(doc.file_size)/1024/1024).toFixed(2) }} Mo · {{ dateLabel(new Date(Number(doc.created_at)*1000).toISOString().slice(0,10)) }}</small></div><a v-if="doc.file_available" class="subtle-button" :href="documentUrl(doc)" target="_blank" rel="noopener noreferrer">Ouvrir ↗</a><span v-else class="document-missing">Fichier introuvable dans Nextcloud</span><button class="row-delete" title="Retirer le lien" @click="removeDocument(doc)">×</button></article></div>
          <div v-else class="panel-empty">Aucun document pour ce filtre. Ajoutez une facture ou un justificatif pour commencer.</div>
        </section>
      </section>

      <section v-else-if="page === 'settings'" class="page-content">
        <div class="page-heading"><div><span class="eyebrow">CONNEXIONS</span><h1>Intégrations</h1><p>Connectez Garage aux applications Nextcloud que vous utilisez déjà.</p></div></div>
        <section class="integration-card"><div class="integration-head"><span class="integration-logo">B</span><div><h2>Budget — Otherworld</h2><p>Synchronisation des dépenses et des transactions de carburant.</p></div><span :class="['integration-state', budgetStatus.connected ? 'connected' : '']">{{ budgetStatus.connected ? 'Connecté' : 'Non connecté' }}</span></div><div class="integration-details"><b>Ce qui sera synchronisé</b><ul><li>Import manuel des dépenses Budget depuis plusieurs comptes.</li><li>Création d'une dépense Budget lorsqu'un plein est enregistré dans Garage.</li><li>Rapprochement par identifiant de transaction pour empêcher les doublons.</li><li>Conservation de la synchronisation bancaire dans Budget (aucun accès bancaire direct depuis Garage).</li></ul></div><p class="integration-note">La connexion utilise un mot de passe d'application Nextcloud dédié, chiffré côté serveur. Aucun identifiant bancaire ni accès Enable Banking n'est stocké dans Garage.</p><div v-if="!budgetStatus.connected" class="budget-connect-form"><label>Identifiant utilisé lors de la création du mot de passe d’application<input v-model.trim="budgetLoginName" type="text" autocomplete="username" placeholder="UID Nextcloud ou adresse e-mail" /></label><label>Mot de passe d’application Nextcloud<input v-model="budgetPassword" type="password" autocomplete="new-password" placeholder="xxxx-xxxx-xxxx-xxxx" /></label><button class="primary-button" :disabled="budgetLoading || !budgetPassword || !budgetLoginName.trim()" @click="connectBudget">{{ budgetLoading ? 'Vérification…' : 'Connecter Budget' }}</button></div><div v-if="budgetError" class="budget-error-panel" role="alert"><b>Connexion Budget impossible</b><p>{{ budgetError }}</p><small>L’identifiant doit être exactement celui utilisé dans la session Nextcloud lorsque le mot de passe d’application a été généré (UID ou adresse e-mail). Les détails techniques sont consignés dans <code>garage-budget.log</code>.</small><button type="button" class="secondary-button" @click="budgetError = ''">Masquer</button></div><div v-else class="budget-connected-panel"><p><b>Connexion active.</b> Garage peut consulter les comptes et catégories Budget, importer les dépenses de plusieurs comptes et créer une dépense lors de l'enregistrement d'un plein.</p><div class="form-grid"><label>Compte utilisé par défaut<select v-model="budgetAccountId"><option v-for="a in eligibleBudgetAccounts" :key="a.id" :value="String(a.id)">{{ a.name }} · {{ a.currency }}</option></select></label><label>Catégorie carburant<select v-model="budgetCategoryId"><option value="">Sans catégorie</option><option v-for="c in budgetCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select></label></div><button class="secondary-button" @click="disconnectBudget">Déconnecter Budget</button></div></section>
      </section>

      <div v-if="loading" class="loading-overlay"><span class="spinner"></span>Chargement de votre garage…</div>
    </main>

    <div v-if="modal" class="modal-backdrop" @click.self="closeModal">
      <section class="record-modal" role="dialog" aria-modal="true">
        <header><div><span class="eyebrow">NOUVEL ENREGISTREMENT</span><h2>{{ modal === 'vehicle' ? (form.id ? 'Modifier le véhicule' : 'Ajouter un véhicule') : ({service:'Nouvel entretien',fuel:'Nouveau plein',expense:'Nouvelle dépense',reminder:'Nouvelle échéance',photo:'Choisir une photo'})[modal] }}</h2></div><button class="close-modal" @click="closeModal">×</button></header>
        <form @submit.prevent="save">
          <template v-if="modal === 'vehicle'">
            <label>Nom du véhicule *<input v-model.trim="form.name" required maxlength="128" placeholder="Ex. voiture principale"></label>
            <div class="form-grid"><label>Marque<input v-model.trim="form.brand" placeholder="MG, Opel…"></label><label>Modèle<input v-model.trim="form.model" placeholder="MG3 Hybrid+"></label></div>
            <div class="form-grid"><label>Immatriculation<input v-model.trim="form.registration" placeholder="AB-123-CD"></label><label>Année modèle<input v-model.number="form.year" type="number" min="1886" :max="new Date().getFullYear()+1"></label></div>
            <div class="form-grid"><label>Motorisation<select v-model="form.fuelType"><option>Essence</option><option>Diesel</option><option>Hybride</option><option>Hybride rechargeable</option><option>Électrique</option><option>GPL</option><option>Autre</option></select></label><label>Moteur / finition<input v-model.trim="form.engine" placeholder="1.5 Hybrid+"></label></div>
            <div class="form-grid"><label>Première mise en circulation<input v-model="form.firstRegistration" type="date"></label><label>Date d'achat<input v-model="form.purchaseDate" type="date"></label></div>
            <div class="form-grid"><label>Prix d'achat (€)<input v-model="form.purchasePrice" type="number" min="0" step="0.01"></label><label>Kilométrage actuel<input v-model="form.currentOdometerKm" type="number" min="0"></label></div>
            <label>Numéro VIN<input v-model.trim="form.vin" maxlength="32"></label>
            <label>Notes<textarea v-model="form.vehicleNotes" rows="2"></textarea></label>
          </template>
          <template v-else-if="modal === 'photo'">
            <p class="photo-search-intro">Photos trouvées automatiquement sur Wikimedia Commons pour <b>{{ photoVehicle?.brand }} {{ photoVehicle?.model }}</b>. Sélectionnez une image pour l'ajouter à la fiche du véhicule.</p>
            <div v-if="photoLoading" class="panel-empty">Recherche d'images en cours…</div>
            <div v-else-if="photoCandidates.length" class="photo-candidate-grid">
              <article v-for="candidate in photoCandidates" :key="candidate.title" class="photo-candidate">
                <img :src="candidate.thumbnailUrl" :alt="candidate.description || candidate.title" loading="lazy" @error="$event.target.hidden = true; $event.target.nextElementSibling.hidden = false"><div class="photo-image-fallback" hidden>Aperçu indisponible<br><small>Ouvrir la source pour vérifier l’image</small></div>
                <div><b>{{ candidate.title.replace('File:', '') }}</b><small>{{ candidate.author || 'Auteur non renseigné' }}</small><small>{{ candidate.license }}</small><a :href="candidate.pageUrl" target="_blank" rel="noopener noreferrer">Voir la source</a></div>
                <button type="button" class="primary-button" :disabled="saving" @click="chooseVehiclePhoto(candidate)">{{ saving ? 'Ajout…' : 'Utiliser cette photo' }}</button>
              </article>
            </div>
            <p class="photo-license-note">Les images restent hébergées sur Wikimedia Commons. L'auteur, la licence et la page source sont conservés dans Garage et affichés sur la fiche du véhicule.</p>
          </template>
          <template v-else>
            <label>Véhicule<select v-model="form.vehicleId" required><option v-for="v in vehicles" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
            <div v-if="modal !== 'reminder'" class="form-grid"><label>Date<input v-model="form.date" type="date" required></label><label v-if="modal === 'service' || modal === 'fuel'">Kilométrage (km)<input v-model="form.odometerKm" type="number" min="0" required></label></div>
            <template v-if="modal === 'service'">
              <div class="form-grid"><label>Type d'intervention<select v-model="form.serviceType"><option>Entretien courant</option><option>Vidange</option><option>Freinage</option><option>Pneumatiques</option><option>Distribution</option><option>Batterie</option><option>Réparation</option><option>Contrôle technique</option><option>Autre</option></select></label><label>Intitulé<input v-model.trim="form.title" required placeholder="Ex. Vidange + filtres"></label></div>
              <label>Garage / prestataire<input v-model.trim="form.provider" placeholder="Nom du garage"></label>
              <div class="form-grid"><label>Main-d'œuvre (€)<input v-model="form.labor" type="number" min="0" step="0.01"></label><label>Pièces (€)<input v-model="form.parts" type="number" min="0" step="0.01"></label></div>
              <div class="form-grid"><label>Prochaine date<input v-model="form.nextDueDate" type="date"></label><label>Prochain km<input v-model="form.nextDueKm" type="number" min="0"></label></div>
              <label>Description<textarea v-model="form.description" rows="3"></textarea></label>
            </template>
            <template v-else-if="modal === 'fuel'">
              <div class="form-grid"><label>Volume (litres)<input v-model="form.liters" type="number" min="0.001" step="0.001" required></label><label>Prix au litre (€)<input v-model="form.unitPrice" type="number" min="0.001" step="0.001" required></label></div>
              <div class="form-grid"><label>Total payé (€)<input v-model="form.total" type="number" min="0.01" step="0.01" placeholder="Calculé automatiquement"></label><label>Station<input v-model="form.station" placeholder="Station-service"></label></div>
              <div v-if="form.budgetTransactionId" class="budget-sync-box"><b>Transaction Budget existante</b><span>Ce plein est associé à une transaction Budget. Les modifications dans Garage ne modifieront pas la transaction Budget.</span></div>
              <label class="check-label"><input v-model="form.fullTank" type="checkbox"> Plein complet</label>
              <div v-if="budgetStatus.connected" class="budget-sync-box"><label class="check-label"><input v-model="form.syncBudget" type="checkbox"> Créer aussi la dépense dans Budget</label><div v-if="form.syncBudget" class="form-grid"><label>Compte Budget<select v-model="form.budgetAccountId" required><option v-for="a in eligibleBudgetAccounts" :key="a.id" :value="String(a.id)">{{ a.name }} · {{ a.currency }}</option></select></label><label>Catégorie<select v-model="form.budgetCategoryId"><option value="">Sans catégorie</option><option v-for="c in budgetCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select></label></div></div>
              <label>Notes<textarea v-model="form.notes" rows="2"></textarea></label>
            </template>
            <template v-else-if="modal === 'expense'">
              <label>Date<input v-model="form.date" type="date" required></label>
              <div class="form-grid"><label>Catégorie<select v-model="form.category"><option>Assurance</option><option>Contrôle technique</option><option>Pneumatiques</option><option>Péage / stationnement</option><option>Réparation</option><option>Accessoires</option><option>Autre</option></select></label><label>Montant (€)<input v-model="form.amount" type="number" min="0.01" step="0.01" required></label></div>
              <label>Description<input v-model.trim="form.title" required placeholder="Ex. Assurance annuelle"></label>
              <label>Notes<textarea v-model="form.notes" rows="2"></textarea></label>
            </template>
            <template v-else-if="modal === 'reminder'">
              <label>Intitulé<input v-model.trim="form.title" required placeholder="Ex. Contrôle technique"></label>
              <label>Type<select v-model="form.reminderType"><option>Entretien</option><option>Contrôle technique</option><option>Assurance</option><option>Administratif</option><option>Autre</option></select></label>
              <div class="form-grid"><label>Échéance date<input v-model="form.dueDate" type="date"></label><label>Échéance km<input v-model="form.dueOdometerKm" type="number" min="0"></label></div>
              <label>Notes<textarea v-model="form.notes" rows="2"></textarea></label>
            </template>
          </template>
          <p v-if="error" class="form-error">{{ error }}</p>
          <footer><button type="button" class="secondary-button" @click="closeModal">{{ modal === 'photo' ? 'Fermer' : 'Annuler' }}</button><button v-if="modal !== 'photo'" type="submit" class="primary-button" :disabled="saving">{{ saving ? 'Enregistrement…' : (form.id ? 'Enregistrer les modifications' : 'Enregistrer') }}</button></footer>
        </form>
      </section>
    </div>
  </div>
</template>
