<script setup>
import { onMounted, ref } from 'vue'

const vehicles = ref([])
const loading = ref(true)
const saving = ref(false)
const error = ref('')
const name = ref('')
const registration = ref('')
const year = ref('')

const endpoint = () => OC.generateUrl('/ocs/v2.php/apps/garage/api/v1/vehicles?format=json')

async function apiRequest(path = '', options = {}) {
  const response = await fetch(endpoint() + path, {
    ...options,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'OCS-APIRequest': 'true',
      ...options.headers,
    },
  })

  const payload = await response.json()
  if (!response.ok || payload?.ocs?.meta?.statuscode >= 400) {
    throw new Error(payload?.ocs?.data?.message || 'Erreur HTTP ' + response.status)
  }
  return payload?.ocs?.data
}

async function loadVehicles() {
  loading.value = true
  error.value = ''
  try {
    const data = await apiRequest()
    vehicles.value = Array.isArray(data) ? data : []
  } catch (exception) {
    error.value = exception.message || 'Impossible de charger les véhicules.'
  } finally {
    loading.value = false
  }
}

async function createVehicle() {
  saving.value = true
  error.value = ''
  try {
    const vehicle = await apiRequest('', {
      method: 'POST',
      body: JSON.stringify({
        name: name.value,
        registration: registration.value || null,
        year: year.value ? Number(year.value) : null,
      }),
    })
    vehicles.value.unshift(vehicle)
    name.value = ''
    registration.value = ''
    year.value = ''
  } catch (exception) {
    error.value = exception.message || 'Impossible d’enregistrer le véhicule.'
  } finally {
    saving.value = false
  }
}

async function deleteVehicle(vehicle) {
  if (!window.confirm('Archiver ' + vehicle.name + ' ?')) return
  error.value = ''
  try {
    await apiRequest('/' + vehicle.id, { method: 'DELETE' })
    vehicles.value = vehicles.value.filter((item) => item.id !== vehicle.id)
  } catch (exception) {
    error.value = exception.message || 'Impossible d’archiver le véhicule.'
  }
}

onMounted(loadVehicles)
</script>

<template>
  <main class="garage">
    <header class="garage__header">
      <div>
        <h1>Garage</h1>
        <p>Votre parc automobile et son suivi d’entretien</p>
      </div>
      <span class="garage__count">{{ vehicles.length }} véhicule(s)</span>
    </header>

    <p v-if="error" class="garage__error" role="alert">{{ error }}</p>

    <form class="garage__form" @submit.prevent="createVehicle">
      <h2>Ajouter un véhicule</h2>
      <div class="garage__fields">
        <label>
          Nom du véhicule
          <input v-model.trim="name" maxlength="128" required placeholder="Ex. voiture principale">
        </label>
        <label>
          Immatriculation
          <input v-model.trim="registration" maxlength="32" placeholder="Facultatif">
        </label>
        <label>
          Année
          <input v-model.number="year" type="number" min="1886" :max="new Date().getFullYear() + 1" placeholder="Facultatif">
        </label>
        <button type="submit" :disabled="saving || !name.trim()">
          {{ saving ? 'Enregistrement…' : 'Ajouter' }}
        </button>
      </div>
    </form>

    <p v-if="loading" class="garage__muted">Chargement des véhicules…</p>
    <section v-else-if="vehicles.length" class="garage__grid" aria-label="Véhicules">
      <article v-for="vehicle in vehicles" :key="vehicle.id" class="garage__vehicle">
        <div>
          <h2>{{ vehicle.name }}</h2>
          <p>{{ vehicle.registration || 'Immatriculation non renseignée' }}</p>
          <small v-if="vehicle.year">{{ vehicle.year }}</small>
        </div>
        <button class="garage__delete" type="button" @click="deleteVehicle(vehicle)">Archiver</button>
      </article>
    </section>
    <section v-else class="garage__empty">
      <h2>Votre garage est vide</h2>
      <p>Ajoutez votre premier véhicule pour commencer.</p>
    </section>
  </main>
</template>
