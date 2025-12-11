@extends('layouts.layout')

{{-- Page title --}}
@section('title')
    User Profile
@stop
{{-- page level styles --}}
@section('header_styles')
@stop
{{-- Page content --}}
@section('content')
    <div class="header-area">
        <div class="row align-items-center">
            <!-- nav and search button -->
            <div class="col-md-12 col-sm-12 clearfix">
                <div class="nav-btn pull-left">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
                <div class="search-box pull-left">
                    <div class="page-title-area">
                        <div class="row align-items-center">
                            <div class="col">
                                <div class="breadcrumbs-area clearfix">
                                    <h4 class="page-title pull-left"> User Profile > Edit</h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6 col-sm-12 mt-2">
            <div class="card">
                <div class="card-body">

                    @include('notifications')
                    <form class="needs-validation" novalidate="" action="{{route('user.profile.update')}}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <input hidden name="uid" value="{{$user->id}}">
                        <div class="form-group">
                            <label class="col-form-label" for="username">Username</label>
                            <input type="text" class="form-control" id="username" name="username" value="{{ $user->username }}" readonly>
                            <div class="text-success"></div>
                        </div>
                        <div class="form-group">
                            <label class="col-form-label" for="name">User Name</label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ $user->name }}" required>
                            <div class="text-success"></div>
                        </div>
                        <div class="form-group">
                            <label class="col-form-label" for="email">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" value="{{$user->email}}">
                            <div class="text-success"></div>
                        </div>
                        <!-- Old Password with toggle -->
                        <div class="form-group">
                            <label class="col-form-label" for="oldpassword">Old Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="oldpassword" name="oldpassword" autocomplete="off">
                                <div class="input-group-append">
                                    <span class="input-group-text toggle-password bg-white" data-target="#oldpassword">
                                        <i class="fa fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="text-success"></div>
                        </div>
                        <!-- New Password with toggle -->
                        <div class="form-group">
                            <label class="col-form-label" for="password">New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password" name="password" autocomplete="off">
                                <div class="input-group-append">
                                    <span class="input-group-text toggle-password bg-white" data-target="#password">
                                        <i class="fa fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="text-success"></div>
                        </div>
                        <!-- Confirm Password with toggle -->
                        <div class="form-group">
                            <label class="col-form-label" for="passwordconfirm">Confirm Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="passwordconfirm" name="passwordconfirm" autocomplete="off">
                                <div class="input-group-append">
                                    <span class="input-group-text toggle-password bg-white" data-target="#passwordconfirm">
                                        <i class="fa fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="text-success"></div>
                        </div>
                        <button type="submit" class="btn btn-success mt-4 pr-4 pl-4"><i class="ti-save"> </i> Update</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@stop

{{-- page level scripts --}}
@section('footer_scripts')
    <script>
        $('.needs-validation').on('submit', function(event) {
            let form = $(this);
            if (form[0].checkValidity() === false) {
                event.preventDefault();
                event.stopPropagation();
            }else{
                $(":submit", this).attr("disabled", "disabled");
            }
            form[0].classList.add('was-validated');
        });

        $(document).ready(function() {
            const toggleButtons = document.querySelectorAll('.toggle-password');
            toggleButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault(); // Prevent form submission if button is clicked
                    const targetId = this.getAttribute('data-target');
                    const target = document.querySelector(targetId);
                    const icon = this.querySelector('i');

                    if (target) {
                        if (target.type === 'password') {
                            target.type = 'text';
                            icon.classList.replace('fa-eye', 'fa-eye-slash');
                        } else {
                            target.type = 'password';
                            icon.classList.replace('fa-eye-slash', 'fa-eye');
                        }
                    }
                });
            });
        });
    </script>
@stop
