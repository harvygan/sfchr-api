@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h1 class="mb-4">Dashboard Overview</h1>
    <div class="row row-cols-1 row-cols-md-3 g-4">
        <div class="col">
            <div class="card p-3">
                <h2>Users</h2>
                <p>1,250 active users</p>
            </div>
        </div>
        <div class="col">
            <div class="card p-3">
                <h2>Sales</h2>
                <p>$47,000 this month</p>
            </div>
        </div>
        <div class="col">
            <div class="card p-3">
                <h2>Performance</h2>
                <p>99.9% uptime</p>
            </div>
        </div>
    </div>
@endsection
