<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class McpTokenController extends Controller
{
    public function index(Request $request)
    {
        $tokens = $request->user()->tokens()->latest()->get();

        return view('mcp.index', compact('tokens'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $token = $request->user()->createToken($data['name']);

        return redirect()->route('admin.mcp.index')
            ->with('success', 'MCP token created. Copy it now. It is shown only once.')
            ->with('new_token', $token->plainTextToken);
    }

    public function destroy(Request $request, int $token)
    {
        $deleted = $request->user()->tokens()->where('id', $token)->delete();

        return redirect()->route('admin.mcp.index')
            ->with($deleted ? 'success' : 'error', $deleted ? 'MCP token revoked.' : 'Token not found.');
    }
}
