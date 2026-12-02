<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_showcase_is_fictional_unverified_and_separate_from_actual_reviews(): void
    {
        $this->app->instance('env','local');
        $data=$this->getJson('/api/reviews/showcase')->assertOk()->assertJsonPath('data.enabled',true)->assertJsonPath('data.origin','PROJECT_FIXTURE')
            ->assertJsonPath('data.summary.average',4.75)->assertJsonCount(8,'data.reviews')->json('data');
        foreach($data['reviews'] as $review) {
            $this->assertContains($review['rating'],[4,5]);$this->assertFalse($review['verified_purchase']);$this->assertSame('PROJECT_FIXTURE',$review['origin']);
            $this->assertStringStartsWith('/',$review['product_url']);$this->assertArrayNotHasKey('order_id',$review);
        }
        $this->assertDatabaseCount('product_reviews',0);$this->assertDatabaseCount('orders',0);$this->assertDatabaseCount('payments',0);
        $this->getJson('/api/reviews/highlights')->assertOk()->assertJsonCount(0,'data.reviews')->assertJsonPath('data.summary.total',0);
    }

    public function test_showcase_is_disabled_outside_local_even_when_flag_is_true(): void
    {
        config(['review_showcase.enabled'=>true]);
        foreach(['production','staging','testing'] as $env) {
            $this->app->instance('env',$env);
            $this->getJson('/api/reviews/showcase')->assertOk()->assertJsonPath('data.enabled',false)->assertJsonCount(0,'data.reviews')->assertJsonPath('data.summary',null);
        }
    }

    public function test_local_showcase_can_be_disabled(): void
    {
        $this->app->instance('env','local');config(['review_showcase.enabled'=>false]);
        $this->getJson('/api/reviews/showcase')->assertOk()->assertJsonPath('data.enabled',false)->assertJsonCount(0,'data.reviews');
    }
}
