<script setup lang="ts">
import axios from 'axios';
import { onMounted, ref } from 'vue';

import Readout from '@/components/lcars/Readout.vue';
import Section from '@/components/lcars/Section.vue';
import Status from '@/components/lcars/Status.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { pad } from '@/lib/utils';

const weather = ref<any[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);
const locationName = ref('Current Location');
const showManualInput = ref(false);
const manualLocation = ref('');
const selectedPeriod = ref<any | null>(null);

const searchLocation = async () => {
    if (!manualLocation.value.trim()) return;

    loading.value = true;
    error.value = null;

    try {
        // Use OpenStreetMap Nominatim API for geocoding
        const response = await axios.get(
            'https://nominatim.openstreetmap.org/search',
            {
                params: {
                    q: manualLocation.value,
                    format: 'json',
                    limit: 1,
                },
            },
        );

        if (response.data && response.data.length > 0) {
            const result = response.data[0];
            const lat = parseFloat(result.lat);
            const lng = parseFloat(result.lon);

            locationName.value = result.display_name.split(',')[0];
            await fetchWeather(lat, lng);
            showManualInput.value = false;
        } else {
            error.value = 'Location not found. Please try a different search.';
        }
    } catch {
        error.value = 'Failed to search location.';
    } finally {
        loading.value = false;
    }
};

// 1. The function to get coordinates from the browser
const getUserLocation = () => {
    loading.value = true;
    error.value = null;

    if (!navigator.geolocation) {
        error.value = 'Geolocation is not supported by this browser.';
        loading.value = false;
        return;
    }

    // Request the position
    navigator.geolocation.getCurrentPosition(
        // Success Callback
        (position) => {
            fetchWeather(position.coords.latitude, position.coords.longitude);
        },
        // Error Callback
        (err: GeolocationPositionError) => {
            console.error(err);
            loading.value = false;
            switch (err.code) {
                case err.PERMISSION_DENIED:
                    error.value =
                        'Location permission denied. Please enable it to see weather.';
                    break;
                case err.TIMEOUT:
                    error.value = 'Location request timed out.';
                    break;
                default:
                    error.value = 'Unable to retrieve location.';
            }
        },
        // Options
        {
            enableHighAccuracy: false, // Set true only if you need street-level precision (uses more battery)
            timeout: 10000, // Wait 10 seconds max
            maximumAge: 60000, // Reuse cached location if it's less than 1 min old
        },
    );
};

// 2. Fetch weather using the coordinates we just found
const fetchWeather = async (lat: number, lon: number) => {
    try {
        // Pass the coordinates to your Laravel controller
        const response = await axios.get('/api/weather', {
            params: { lat, lng: lon },
        });

        // Take the first 3 periods
        weather.value = response.data.slice(0, 3);
    } catch (err) {
        error.value = 'Weather unavailable.';
        console.error(err);
    } finally {
        loading.value = false;
    }
};

// 3. Trigger on mount
onMounted(() => {
    getUserLocation();
});
</script>

<template>
    <Section
        :title="locationName"
        :count="weather.length ? `${pad(weather.length)} periods` : undefined"
    >
        <template #actions>
            <Button
                variant="tertiary"
                size="sm"
                shape="cap-right"
                @click="getUserLocation"
            >
                Refresh
            </Button>
        </template>

        <Status v-if="loading" tone="info" pulse>Locating</Status>

        <Alert v-else-if="error" variant="warning">
            <AlertTitle>No weather data</AlertTitle>
            <AlertDescription>{{ error }}</AlertDescription>
            <Button v-if="!showManualInput" @click="showManualInput = true">
                Enter location
            </Button>
        </Alert>

        <form
            v-if="showManualInput"
            class="flex flex-wrap items-end gap-4"
            @submit.prevent="searchLocation"
        >
            <div class="lc-field w-80">
                <Label for="weather-location">Location</Label>
                <Input
                    id="weather-location"
                    v-model="manualLocation"
                    placeholder="City or address"
                />
            </div>
            <div class="lc-btn-group">
                <Button type="submit" shape="cap-left">Search</Button>
                <Button
                    type="button"
                    variant="outline"
                    shape="cap-right"
                    @click="showManualInput = false"
                >
                    Cancel
                </Button>
            </div>
        </form>

        <div
            v-else-if="weather.length"
            class="grid gap-1 md:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="period in weather"
                :key="period.number"
                class="flex flex-col items-start gap-4 bg-surface-100 p-4"
            >
                <Readout
                    :label="period.name"
                    :value="period.temperature"
                    :unit="`°${period.temperatureUnit}`"
                    tone="accent"
                />
                <p>{{ period.shortForecast }}</p>
                <Button
                    size="sm"
                    variant="outline"
                    class="mt-auto"
                    :aria-label="`${period.name} details`"
                    @click="selectedPeriod = period"
                >
                    Details
                </Button>
            </div>
        </div>

        <Dialog
            :open="!!selectedPeriod"
            @update:open="(open) => !open && (selectedPeriod = null)"
        >
            <DialogContent>
                <DialogTitle>{{ selectedPeriod?.name }}</DialogTitle>
                <DialogDescription class="text-base text-ink">
                    {{ selectedPeriod?.detailedForecast }}
                </DialogDescription>
            </DialogContent>
        </Dialog>
    </Section>
</template>
