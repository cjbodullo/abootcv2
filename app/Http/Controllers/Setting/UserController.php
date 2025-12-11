<?php namespace App\Http\Controllers\Setting;

use App\Http\Controllers\WsController;
use App\Models\User;
use App\Models\UserLocations;
use Cartalyst\Sentinel\Checkpoints\NotActivatedException;
use Cartalyst\Sentinel\Checkpoints\ThrottlingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Laravel\Socialite\Facades\Socialite;
use Cartalyst\Sentinel\Laravel\Facades\Sentinel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;

class UserController extends WsController
{
    public function index(Request $request)
    {
        if(Sentinel::check()) return Redirect::route('dashboard');
        try {
            DB::connection()->getPdo();
        }catch(\Exception $e){
            Log::info($e->getMessage());
            return View('user.login')->with('error','Could not connect to the database');
        }
        return View('user.login');
    }

    /**
     * Microsoft API integration
     */
    public function login_microsoft(Request $request)
    {
        Session::put('geo_lat', $request->get('lat'));
        Session::put('geo_lng', $request->get('lng'));
        return Socialite::driver('microsoft')->redirect();
    }

    public function login_callback(Request $request)
    {
        $user_microsoft = Socialite::driver('microsoft')->user();
        try {
            if(!$user = DB::table('users as u')
                ->join('role_users as ru', 'ru.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ru.role_id')
                ->select('u.*','r.slug')
                ->where('u.email',$user_microsoft->getEmail())->first())
            {
                return Redirect::route('login')->with('error', 'Current user does not exist in this Portal!');
            }

            $sentinelUser = Sentinel::findById($user->id);
            if ($sentinelUser) {
                Sentinel::login($sentinelUser);
            }else{
                $newUser = User::create([
                    'name' => $user_microsoft->getName(),
                    'email' => $user_microsoft->getEmail(),
                    // Add any other necessary fields
                    'password' => Hash::make('admin'),
                ]);

                $newUser->roles()->attach(DB::table('roles')->where('slug','staff')->value('id'));
                Sentinel::login($newUser);
            }

            $ids = [];
            if ($user = Sentinel::getUser()) {
                $user_locations = DB::table('user_locations')
                    ->where('user_id', $user->id)
                    ->value('location_ids');
                $ids = $user_locations ? json_decode($user_locations, true) : [];
            }

            $loc = DB::table('primary_location')->orderBy('id')->first();
            if (!Sentinel::inRole('superadmin')) {
                $loc =  (!empty($ids) && !empty($ids[0])) ? DB::table('primary_location')->where('id', $ids[0])->first()
                    : DB::table('primary_location')->orderBy('id')->first();
            }

            if ($loc) {
                Session::put('p_loc', $loc->id);
                Session::put('p_loc_name', $loc->location);
                Session::put('p_loc_color', $loc->location_color);
                Session::put('p_loc_email', $loc->location_email);
            }

            return Redirect::route('dashboard')->with('success', 'Welcome to Sign in Training Course Portal');

        } catch (NotActivatedException $e) {
            return Redirect::route('login')->with('error', 'Your account is not activated.');

        } catch (ThrottlingException $e) {
            return Redirect::route('login')->with('error', "Too many login attempts. Please try again in {$e->getDelay()} seconds.");

        } catch (\Exception $e) {
            Log::error('Microsoft OAuth login error: ' . $e->getMessage());
            return back()->withInput()->withErrors(['error' => 'An unexpected error occurred. Please try again later.']);
        }
    }

    ///////////////////End Microsoft API integration////////////////////////////////

    public function loginAdmin(Request $request){

        try {
            DB::connection()->getPdo();
        }catch(\Exception $e){
            return View('user.login')->with('error','Could not connect to the database');
        }

        try {
            $rules = array(
                'username'     => 'required',
                'password'  => 'required|between:3,32'
            );

            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return Redirect::route('login')->with('info','Please input correct values');
            }

            if(!$user = DB::table('users as u')
                ->join('role_users as ru', 'ru.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ru.role_id')
                ->select('u.*','r.slug')
                ->where('u.username',$request->get('username'))->first())
            {
                return Redirect::route('login')->with('error', 'Incorrect Username or password!');
            }

            // Try to log the User in
            if (Sentinel::authenticate($request->only(['username','password'])))
            {
                $ids = [];
                if ($user = Sentinel::getUser()) {
                    $user_locations = DB::table('user_locations')
                        ->where('user_id', $user->id)
                        ->value('location_ids');
                    $ids = $user_locations ? json_decode($user_locations, true) : [];
                }

                $loc = DB::table('primary_location')->orderBy('id')->first();
                if (!Sentinel::inRole('superadmin')) {
                    $loc =  (!empty($ids) && !empty($ids[0])) ? DB::table('primary_location')->where('id', $ids[0])->first()
                        : DB::table('primary_location')->orderBy('id')->first();
                }

                if ($loc) {
                    Session::put('p_loc', $loc->id);
                    Session::put('p_loc_name', $loc->location);
                    Session::put('p_loc_color', $loc->location_color);
                    Session::put('p_loc_email', $loc->location_email);
                }

                Session::put('geo_lat', $request->get('geo_latitude'));
                Session::put('geo_lng', $request->get('geo_longitude'));

                return Redirect::route('dashboard')->with('success', 'Welcome to Signing in Training Course Portal');
            }
            return Redirect::route('login')->with('error', 'Incorrect Username or password!');

        } catch (NotActivatedException $e) {
            return Redirect::route('login')->with('error', 'Your account is not activated.');

        } catch (ThrottlingException $e) {
            return Redirect::route('login')->with('error', "Too many login attempts. Please try again in {$e->getDelay()} seconds.");

        } catch (\Exception $e) {
            Log::error('Microsoft OAuth login error: ' . $e->getMessage());
            return back()->withInput()->withErrors(['error' => 'An unexpected error occurred. Please try again later.']);
        }
    }

    public function getLogout()
    {
        // Log the User out
        Sentinel::logout();
        Session()->flush();
        return Redirect::route('login');
    }

    public function profile(Request $request){

        try {
            $user_id = '';
            if(Sentinel::check()) {
                $user_id = Sentinel::getUser()->id;
            }
            DB::beginTransaction();
            $user = DB::table('users as u')
                ->join('role_users as ru', 'ru.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ru.role_id')
                ->join('activations as a', 'a.user_id', '=', 'u.id')
                ->select('u.*','r.slug','r.id as role_id')
                ->where('u.id',$user_id)
                ->first();

            DB::commit();

            return view('user.profile',compact('user'));
        }catch(\Exception $e){
            DB::rollBack();
            return back()->with('error', "Server Errors");
        }
    }

    /**
     */
    public function profile_update(Request $request)
    {
        $user_id = $request->get('uid');
        // Basic validation rules
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user_id,
        ];
        // Add password rules if password is being changed
        if ($request->has('oldpassword') && !empty($request->oldpassword)) {
            $rules['oldpassword'] = 'required';
            $rules['password'] = 'required|string|min:4';
            $rules['passwordconfirm'] = 'required|same:password';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return redirect()->back()->with('error', $validator->errors()->first())->withInput();
        }

        try {
            DB::beginTransaction();
            $user = DB::table('users')->where('id', $user_id)->first();
            if (!$user) {
                return redirect()->back()->with('error', 'User not found');
            }
            $updateData = [
                'name' => $request->name,
                'email' => $request->email,
                'updated_at' => now()
            ];

            if ($request->has('oldpassword') && !empty($request->oldpassword)) {
                if (!Hash::check($request->oldpassword, $user->password)) {
                    return redirect()->back()->with('error', 'Incorrect old password');
                }
                $updateData['password'] = Hash::make($request->password);
            }
            DB::table('users')->where('id', $user_id)->update($updateData);

            DB::commit();
            return redirect()->route('user.profile')->with('success', 'Profile updated successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error($e->getMessage());
            return redirect()->route('user.profile')->with('error', 'Failed to update profile. Please try again.');
        }
    }

    /**
     * Location changing
     */
    public function set_plocation(Request $request){
        try {
            DB::beginTransaction();
            $id = $request->get('primary_location');
            Session::put('p_loc',$id);
            Session::put('insight','no');
            Session::put('p_loc_name',DB::table('primary_location')->where('id',$id)->first()->location);
            Session::put('p_loc_color',DB::table('primary_location')->where('id',$id)->first()->location_color);
            Session::put('p_loc_email',DB::table('primary_location')->where('id',$id)->first()->location_email);
            DB::commit();
            return Redirect::back();
        }catch(\Exception $e){
            DB::rollBack();
            return back()->with('error', "Loading Failed!");
        }
    }

    /////////////////////////////////////////

    /**
     * User management
     * list, create, store, update, profile, password reset, delete
     */

    public function user_list(Request $request){

        try {
            $users = DB::table('users as u')
                ->join('role_users as ru', 'ru.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ru.role_id')
                ->join('activations as a', 'a.user_id', '=', 'u.id')
                ->leftjoin('user_locations as ul','ul.user_id','=','u.id')
                ->select('u.*','a.completed','r.slug as role_slug','r.name as role_name','ul.staff_position','ul.location_ids','ul.fm','ul.qc')
                ->where('a.completed',1)
                ->where('r.slug','!=','superadmin')
                ->get();
            DB::commit();

            $locations = DB::table('primary_location')->get();

            return View('user.index', compact('users','locations'));

        }catch(\Exception $e){
            return Redirect::route('settings')->with('error','Users loading failed');
        }
    }

    public function create(){

        try {
            DB::beginTransaction();

            $roles = DB::table('roles')->select('id','name')->where('slug','!=','superadmin')->get();
            $locations = DB::table('primary_location')->get();
            DB::commit();
            return view('user.create',compact('roles','locations'));
        }catch(\Exception $e){
            DB::rollBack();
            return back()->with('error', "Server Errors");
        }
    }

    public function edit($id){

        try {
            DB::beginTransaction();
            $roles = DB::table('roles')->select('id','name')->where('slug','!=','superadmin')->get();
            $user = DB::table('users as u')
                ->join('role_users as ru', 'ru.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ru.role_id')
                ->join('activations as a', 'a.user_id', '=', 'u.id')
                ->select('u.*','r.slug','r.id as role_id')
                ->where('u.id',$id)
                ->first();

            $user->qc = 0;
            $user->fm = 0;

            $locations = DB::table('primary_location')->get();
            $staff_position = '';
            $location_ids = array();
            $user_loc = DB::table('user_locations')->where('user_id',$id)->first();

            if($user_loc != null){
                $staff_position = $user_loc->staff_position;
                $location_ids = json_decode($user_loc->location_ids);
                $user->qc = $user_loc->qc;
                $user->fm = $user_loc->fm;
            }
            DB::commit();

            return view('user.edit',compact('user','roles','locations','location_ids','staff_position'));
        }catch(\Exception $e){
            DB::rollBack();
            Log::info($e->getMessage());
            return back()->with('error', "Server Errors");
        }
    }

    /**
     * @param Request $request
     * @return mixed
     */
    public function store(Request $request){

        $rule1 = array(
            'username'      => 'required|unique:users',
        );

        $validator = Validator::make($request->all(), $rule1);
        if ($validator->fails()) {
            return redirect()->back()->with('error',$validator->errors()->first())->withInput();
        }

        $rule2 = array(
            'password'      => 'required|between:3,32',
            'passwordconfirm' => 'required|same:password',
            'name'          => 'required',
        );

        $validator = Validator::make($request->all(), $rule2);
        if ($validator->fails()) {
            return redirect()->back()->with('error','Please input all fields correctly')->withInput($request->input());
        }

        try {
            DB::beginTransaction();

            $rid = $request->get('rid');
            //$role = DB::table('roles')->where('id',$request->get('rid'))->select('*')->first();

            $user = new User();
            $user->username     = $request->get('username');
            $user->name         = $request->get('name');
            $user->name         = $request->get('name');
            $user->password     = Hash::make($request->get('password'));
            $user->email        = $request->get('email');
            $user->last_login   = date('Y-m-d H:i:s');
            $user->save();

            $locations = DB::table('primary_location')->get();

            $ids = array();
            foreach ($locations as $item){
                if($request->get('location_'.$item->id) == 'on'){
                    array_push($ids,$item->id);
                }
            }

            $qc = $request->get('qc') == 'on'?0:1;
            $fm = $request->get('fm') == 'on'?0:1;

            $user_location = new UserLocations();
            $user_location->user_id = $user->id;
            $user_location->location_ids = json_encode($ids);
            $user_location->staff_position = $request->get('staff_position');
            $user_location->qc = $qc;
            $user_location->fm = $fm;
            $user_location->save();

            //role_user Table
            DB::table('role_users')->insert(['user_id'=>$user->id, 'role_id'=>$rid]);
            //Activations Table
            DB::table('activations')->insert(['user_id'=>$user->id, 'completed'=>1]);
            DB::commit();

            return Redirect::route('settings.user')->with('success', "Successful Added!");

        }catch(\Exception $e){
            Log::info($e->getMessage());
            DB::rollBack();
            return redirect()->back()->with('error', "Failed Adding");
        }
    }

    /**
     * @param Request $request
     * @return mixed
     */
    public function update(Request $request){

        $rules = array(
            'username'       => 'required|unique:users',
            'name' => 'required'
        );

        $user_id  = $request->get('uid');
        $role_id  = $request->get('rid');
        $name     = $request->get('name');
        $email     = $request->get('email');
        $qc = $request->get('qc') == 'on'?0:1;
        $fm = $request->get('fm') == 'on'?0:1;

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return redirect()->back()->with('error',$validator->errors()->first())->withInput();
        }
        try {
            DB::beginTransaction();
            DB::table('users')->where('id',$user_id)->update([
                'name'  => $name,
                'email'  => $email,
                'updated_at'=> date('Y-m-d H:i:s')
            ]);
            $locations = DB::table('primary_location')->get();
            DB::table('user_locations')->where('user_id',$user_id)->delete();

            $ids = array();
            foreach ($locations as $item){
                if($request->get('location_'.$item->id) == 'on'){
                    $ids[] = $item->id;
                }
            }

            if(count(DB::table('user_locations')->where('user_id')->get()) > 0){
                DB::table('user_locations')->where('user_id',$user_id)->update([
                    'location_ids' => json_encode($ids),
                    'staff_position'=>$request->get('staff_position'),
                    'qc'=>$qc,
                    'fm'=>$fm
                ]);
            }else{
                $user_location = new UserLocations();
                $user_location->user_id = $user_id;
                $user_location->location_ids = json_encode($ids);
                $user_location->staff_position = $request->get('staff_position');
                $user_location->qc = $qc;
                $user_location->fm = $fm;
                $user_location->save();
            }

            //role_user Table
            DB::table('role_users')->where('user_id',$user_id)->update([
                'role_id'=>$role_id
            ]);

            DB::commit();
            return Redirect::route('settings.user')->with('success', "Updated a user information successfully");

        }catch(\Exception $e){
            Log::info($e->getMessage());
            DB::rollBack();
            return redirect()->back()->with('error', "Failed updating!");
        }
    }

    //deny admin
    public function delete(Request $request){
        $id = $request->get('uid');
        try {
            DB::beginTransaction();
            DB::table('activations')->where('user_id',$id)->update([
                'user_id' => 0
            ]);
            DB::commit();
            return  Redirect::route('settings.user')->with('success', 'Deleted a User Successfully');
        }catch(\Exception $e){
            Log::info($e->getMessage());
            DB::rollBack();
            return  Redirect::route('settings.user')->with('error', 'Failed deleting');
        }
    }

    public function format(Request $request){
        $id = $request->get('uid');
        try {
            DB::beginTransaction();
            $user = DB::table('users')->where('id',$id)->first();
            DB::table('users')->where('id',$id)->update([
                'password'      => Hash::make('admin'),
                'updated_at'    => date('Y-m-d H:i:s')
            ]);
            DB::commit();
            return  Redirect::route('settings.user')->with('success', $user->name.' reset password as "admin"');
        }catch(\Exception $e){
            Log::info($e->getMessage());
            DB::rollBack();
            return  Redirect::route('settings.user')->with('error', 'Failed reset password!');
        }
    }
}
