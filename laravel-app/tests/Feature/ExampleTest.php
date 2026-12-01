<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_setup_pages_render_seeded_school_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get('/')->assertStatus(200)->assertSee('Ayesha Tariq')->assertSee('Grade 1 Red');
        $this->get('/subjects')->assertStatus(200)->assertSee('Mathematics');
        $this->get('/teachers')->assertStatus(200)->assertSee('Nimra Chaudhry');
        $this->get('/classes')->assertStatus(200)->assertSee('Grade 8 Blue');
        $this->get('/allocations')->assertStatus(200)->assertSee('Faisal Iqbal');
        $this->get('/timetable/generate')->assertStatus(200)->assertSee('Genetic Algorithm');
    }
}
